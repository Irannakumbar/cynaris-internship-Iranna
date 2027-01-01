<?php

namespace App\Services;

use App\Models\ResumeAnalysis;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ResumeIntelligenceService
{
    /**
     * Authoritative backend calculation for overall ATS score (never trusts LLM math).
     */
    public function calculateOverallScore(
        int $keywordMatch,
        int $formatting,
        int $experience,
        int $skillsMatch
    ): int {
        return (int) round(($keywordMatch + $formatting + $experience + $skillsMatch) / 4);
    }

    /**
     * Store PDF safely with a unique UUID filename, send to Python Docling extractor, and persist.
     */
    public function uploadAndExtract(User $user, UploadedFile $file): ResumeAnalysis
    {
        $maxBytes = (int) config('services.resume.max_file_size', 5 * 1024 * 1024);
        $rawBytes = file_get_contents($file->getRealPath());

        if ($rawBytes === false || strlen($rawBytes) === 0) {
            throw new RuntimeException('Uploaded PDF file is empty.', 422);
        }
        if (strlen($rawBytes) > $maxBytes) {
            throw new RuntimeException('Uploaded PDF exceeds the maximum allowed size.', 422);
        }
        if (! str_starts_with(ltrim($rawBytes), '%PDF-')) {
            throw new RuntimeException('Uploaded file is not a valid PDF document.', 422);
        }

        $safeDir = trim((string) config('services.resume.storage_path', 'resumes'), '/');
        $uniqueName = Str::uuid()->toString() . '.pdf';
        $relativePath = "{$safeDir}/{$user->id}/{$uniqueName}";

        Storage::disk('local')->put($relativePath, $rawBytes);

        $baseUrl = (string) config('services.crewai.url', 'http://127.0.0.1:8010');
        $apiKey = (string) config('services.crewai.api_key', '');
        $timeout = (int) config('services.crewai.timeout', 45);

        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            $headers['X-Service-Key'] = $apiKey;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->attach('file', $rawBytes, $uniqueName)
                ->post($baseUrl . '/resume/extract');
        } catch (ConnectionException $e) {
            Storage::disk('local')->delete($relativePath);
            throw new RuntimeException('Docling extraction service is currently unreachable.', 503);
        }

        if (! $response->successful()) {
            Storage::disk('local')->delete($relativePath);
            $detail = (string) ($response->json('detail') ?? 'Failed to extract resume content.');
            $code = $response->status() === 422 ? 422 : 503;
            throw new RuntimeException($detail, $code);
        }

        $extracted = $response->json('resume');
        if (! is_array($extracted) || trim((string) ($extracted['raw_text'] ?? '')) === '') {
            Storage::disk('local')->delete($relativePath);
            throw new RuntimeException('No readable text could be extracted from the PDF.', 422);
        }

        $cleanOriginalName = mb_substr(basename((string) $file->getClientOriginalName()), 0, 255);

        return ResumeAnalysis::create([
            'user_id' => $user->id,
            'original_filename' => $cleanOriginalName ?: $uniqueName,
            'storage_path' => $relativePath,
            'file_size_bytes' => strlen($rawBytes),
            'extractor' => (string) ($extracted['extractor'] ?? 'docling'),
            'extracted_data' => $extracted,
            'status' => 'extracted',
        ]);
    }

    /**
     * Send extracted resume data + validated JD to Python Groq ATS engine and persist scores.
     */
    public function analyzeAgainstJob(
        ResumeAnalysis $record,
        string $jobDescription,
        ?string $jobTitle = null
    ): ResumeAnalysis {
        $cleanedJd = trim((string) preg_replace('/\s+/', ' ', $jobDescription));
        if (mb_strlen($cleanedJd) < 30) {
            throw new RuntimeException('Job description must contain at least 30 meaningful characters.', 422);
        }

        $baseUrl = (string) config('services.crewai.url', 'http://127.0.0.1:8010');
        $apiKey = (string) config('services.crewai.api_key', '');
        $timeout = (int) config('services.crewai.timeout', 45);

        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            $headers['X-Service-Key'] = $apiKey;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->post($baseUrl . '/resume/analyze', [
                    'resume' => $record->extracted_data,
                    'job_description' => $cleanedJd,
                    'job_title' => $jobTitle,
                ]);
        } catch (ConnectionException $e) {
            $record->update([
                'status' => 'failed',
                'error_message' => 'ATS analysis service is currently unreachable.',
            ]);
            throw new RuntimeException('ATS analysis service is currently unreachable.', 503);
        }

        if (! $response->successful()) {
            $detail = (string) ($response->json('detail') ?? 'ATS scoring failed.');
            $record->update([
                'status' => 'failed',
                'error_message' => $detail,
            ]);
            $code = $response->status() === 422 ? 422 : 503;
            throw new RuntimeException($detail, $code);
        }

        $data = $response->json();
        $scores = $data['scores'] ?? null;

        if (! is_array($scores)) {
            $record->update(['status' => 'failed', 'error_message' => 'Invalid ATS score response.']);
            throw new RuntimeException('Invalid ATS score response.', 503);
        }

        $kw = (int) round((float) ($scores['keyword_match'] ?? -1));
        $fmt = (int) round((float) ($scores['formatting'] ?? -1));
        $exp = (int) round((float) ($scores['experience'] ?? -1));
        $sk = (int) round((float) ($scores['skills_match'] ?? -1));

        foreach ([$kw, $fmt, $exp, $sk] as $val) {
            if ($val < 0 || $val > 100) {
                $record->update(['status' => 'failed', 'error_message' => 'ATS score out of valid 0-100 range.']);
                throw new RuntimeException('ATS score out of valid 0-100 range.', 503);
            }
        }

        // Recalculate overall score authoritatively in Laravel backend.
        $overall = $this->calculateOverallScore($kw, $fmt, $exp, $sk);
        $data['scores'] = [
            'keyword_match' => $kw,
            'formatting' => $fmt,
            'experience' => $exp,
            'skills_match' => $sk,
            'overall' => $overall,
        ];

        $record->update([
            'job_title' => $jobTitle ?: ($data['job_summary']['job_title'] ?? null),
            'job_description' => $cleanedJd,
            'keyword_match_score' => $kw,
            'formatting_score' => $fmt,
            'experience_score' => $exp,
            'skills_match_score' => $sk,
            'overall_score' => $overall,
            'analysis_result' => $data,
            'status' => 'completed',
            'error_message' => null,
        ]);

        return $record->fresh();
    }
}
