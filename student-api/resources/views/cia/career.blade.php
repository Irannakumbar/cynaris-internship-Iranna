<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>CIA Career — Skill Gap Analysis</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/mermaid@10.9.1/dist/mermaid.min.js"></script>
    <style>
        :root {
            --plum: #5b2c6f;
            --plum-dark: #4a235a;
            --mauve: #7d3c98;
            --mauve-soft: #f5eef8;
            --border: #d2b4de;
            --ink: #2c1e34;
            --muted: #6c5b74;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: #faf5fc;
            color: var(--ink);
        }
        .wrap {
            max-width: 1080px;
            margin: 1.5rem auto;
            padding: 0 1rem 2rem;
        }
        .card {
            background: #fff;
            border: 1px solid var(--border);
            border-top: 4px solid var(--plum);
            border-radius: 0.75rem;
            padding: 1.25rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 10px rgba(91, 44, 111, 0.08);
        }
        h1, h2 { margin: 0 0 0.5rem; color: var(--plum-dark); }
        .grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 1rem;
        }
        .row { display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center; }
        input {
            padding: 0.5rem 0.7rem;
            border: 1px solid var(--border);
            border-radius: 0.45rem;
            font: inherit;
            min-width: 240px;
        }
        button {
            background: var(--plum);
            color: #fff;
            border: none;
            border-radius: 0.45rem;
            padding: 0.55rem 1.05rem;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover { background: var(--plum-dark); }
        .badge {
            display: inline-block;
            background: var(--mauve-soft);
            border: 1px solid var(--border);
            color: var(--plum-dark);
            border-radius: 999px;
            padding: 0.2rem 0.65rem;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .score {
            font-size: 2.1rem;
            font-weight: 700;
            color: var(--plum);
        }
        .radar-box { position: relative; height: 340px; }
        ul { padding-left: 1.2rem; margin: 0.5rem 0 0; }
        li { margin-bottom: 0.4rem; }
        @media (max-width: 820px) {
            .grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="row" style="justify-content: space-between;">
            <div>
                <h1>CIA Career Intelligence — Skill Gap Analysis</h1>
                <div style="color: var(--muted); font-size: 0.9rem;">
                    Compares your real Moodle/Laravel learning progress against target role requirements.
                </div>
            </div>
            <span class="badge" id="providerBadge">Provider: {{ $analysis['provider'] }}</span>
        </div>

        <form id="skillGapForm" class="row" style="margin-top: 1rem;">
            <input type="text" id="targetRoleInput" value="{{ $target_role }}" placeholder="Target role (e.g. Full Stack Developer)" required>
            <button type="submit" id="analyzeBtn">Analyze Skill Gaps</button>
        </form>
    </div>

    <div class="grid">
        <div class="card">
            <h2>Skill Readiness Radar Chart</h2>
            <div class="radar-box">
                <canvas id="skillRadarChart"></canvas>
            </div>
        </div>

        <div class="card">
            <h2>Readiness Score</h2>
            <div class="score" id="scoreValue">{{ $analysis['score'] }}%</div>

            <h2 style="margin-top: 1rem;">Identified Gaps</h2>
            <div class="row" id="gapsList">
                @forelse($analysis['gaps'] as $gap)
                    <span class="badge">{{ $gap }}</span>
                @empty
                    <span style="color: var(--muted);">No major skill gaps detected.</span>
                @endforelse
            </div>

            <h2 style="margin-top: 1rem;">Priority Learning Plan</h2>
            <ul id="priorityList">
                @foreach($analysis['priority_learning'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="card" id="careerRecommendationsPanel">
        <div class="row" style="justify-content: space-between; margin-bottom: 0.75rem;">
            <div>
                <h2 style="margin: 0;">Career Recommendations (CrewAI)</h2>
                <div style="color: var(--muted); font-size: 0.88rem;">
                    Generates 3 realistic entry-level career paths from your profile and skill gaps.
                </div>
            </div>
            <button type="button" id="generateRecsBtn">Get 3 Career Recommendations</button>
        </div>
        <div id="recsStatus" style="color: var(--muted); font-size: 0.9rem; margin-bottom: 0.6rem;"></div>
        <div id="recsGrid" class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));"></div>
    </div>

    <div class="card" id="internshipMatchPanel">
        <div class="row" style="justify-content: space-between; margin-bottom: 0.75rem;">
            <div>
                <h2 style="margin: 0;">Internship Matching (ChromaDB Vector Search)</h2>
                <div style="color: var(--muted); font-size: 0.88rem;">
                    Top 5 semantically matched internships ranked by weighted compatibility and skill gaps.
                </div>
            </div>
            <button type="button" id="findInternshipsBtn">Find My Internship</button>
        </div>
        <div id="internshipStatus" style="color: var(--muted); font-size: 0.9rem; margin-bottom: 0.6rem;"></div>
        <div id="internshipGrid" class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));"></div>
    </div>

    <div class="card" id="learningPathPanel">
        <h2 style="margin-top: 0;">8-Week Learning Path Generator (LangGraph Workflow)</h2>
        <div style="color: var(--muted); font-size: 0.88rem; margin-bottom: 0.8rem;">
            Pipeline: AssessState &rarr; IdentifyGaps &rarr; BuildPlan &rarr; ValidatePlan &rarr; OutputPlan (Groq LLM per node).
        </div>
        <form id="learningPathForm" class="row" style="margin-bottom: 0.75rem;">
            <input type="text" id="lpGoalInput" value="{{ $target_role }}" placeholder="Career goal (e.g. Full Stack Developer)" required>
            <select id="lpExpSelect" style="padding: 0.65rem 0.75rem; border: 1px solid var(--border); border-radius: 8px; font-size: 0.95rem;">
                <option value="Beginner">Beginner</option>
                <option value="Intermediate">Intermediate</option>
                <option value="Advanced">Advanced</option>
            </select>
            <input type="number" id="lpHoursInput" value="2" min="0.5" max="12" step="0.5" style="max-width: 120px; padding: 0.65rem 0.75rem; border: 1px solid var(--border); border-radius: 8px; font-size: 0.95rem;" title="Daily study hours">
            <button type="submit" id="generateLpBtn">Generate 8-Week Roadmap</button>
        </form>
        <div id="lpStatus" style="color: var(--muted); font-size: 0.9rem; margin-bottom: 0.6rem;"></div>
        <div id="lpProgressWrap" style="display:none; margin-bottom: 0.75rem;">
            <div style="display:flex; justify-content:space-between; font-size:0.86rem; margin-bottom:0.25rem;">
                <span>Roadmap Progress</span>
                <span id="lpProgressText">0% (0/0 days)</span>
            </div>
            <div style="background:#efe5f6; border-radius:999px; height:10px; overflow:hidden;">
                <div id="lpProgressBar" style="background:var(--plum); height:100%; width:0%;"></div>
            </div>
        </div>
        <div id="lpGapsWrap" class="row" style="margin-bottom: 0.75rem;"></div>
        <div id="lpMermaidContainer" style="display:none; background:#fcf9fe; border:1px solid var(--border); border-radius:8px; padding:0.75rem; overflow-x:auto; margin-bottom:0.85rem;"></div>
        <pre id="lpMermaidFallback" style="display:none; background:#fcf9fe; border:1px solid var(--border); border-radius:8px; padding:0.75rem; overflow-x:auto; font-size:0.8rem; margin-bottom:0.85rem;"></pre>
        <div id="lpWeeksContainer"></div>
    </div>
</div>

<script>
    const initialRadar = @json($analysis['radar']);
    const ctx = document.getElementById('skillRadarChart').getContext('2d');
    let radarChart = new Chart(ctx, {
        type: 'radar',
        data: {
            labels: initialRadar.labels,
            datasets: [
                {
                    label: 'Your Current Level',
                    data: initialRadar.current,
                    backgroundColor: 'rgba(125, 60, 152, 0.25)',
                    borderColor: '#5b2c6f',
                    borderWidth: 2
                },
                {
                    label: 'Target Role Level',
                    data: initialRadar.target,
                    backgroundColor: 'rgba(179, 136, 235, 0.15)',
                    borderColor: '#b388eb',
                    borderDash: [5, 5],
                    borderWidth: 2
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { r: { beginAtZero: true, max: 100 } }
        }
    });

    document.getElementById('skillGapForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const role = document.getElementById('targetRoleInput').value.trim();
        const btn = document.getElementById('analyzeBtn');
        btn.disabled = true;

        try {
            const res = await fetch('/candidate/cia/career/skill-gap', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ target_role: role })
            });
            const data = await res.json();
            if (!res.ok || !data.success) return;

            document.getElementById('scoreValue').textContent = data.score + '%';
            document.getElementById('providerBadge').textContent = 'Provider: ' + data.provider;

            const gapsEl = document.getElementById('gapsList');
            gapsEl.innerHTML = '';
            (data.gaps || []).forEach(g => {
                const span = document.createElement('span');
                span.className = 'badge';
                span.textContent = g;
                gapsEl.appendChild(span);
            });

            const priEl = document.getElementById('priorityList');
            priEl.innerHTML = '';
            (data.priority_learning || []).forEach(p => {
                const li = document.createElement('li');
                li.textContent = p;
                priEl.appendChild(li);
            });

            radarChart.data.labels = data.radar.labels;
            radarChart.data.datasets[0].data = data.radar.current;
            radarChart.data.datasets[1].data = data.radar.target;
            radarChart.update();
        } finally {
            btn.disabled = false;
        }
    });

    document.getElementById('generateRecsBtn').addEventListener('click', async () => {
        const btn = document.getElementById('generateRecsBtn');
        const statusEl = document.getElementById('recsStatus');
        const gridEl = document.getElementById('recsGrid');
        btn.disabled = true;
        statusEl.textContent = 'Running CrewAI Career Advisor...';
        gridEl.innerHTML = '';

        try {
            const res = await fetch('/candidate/cia/career/recommendations', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({
                    education: 'MCA',
                    experience_years: 0,
                    skills: initialRadar.labels.map((name, i) => ({ name, proficiency: initialRadar.current[i] >= 80 ? 7 : 4 })),
                    career_goals: document.getElementById('targetRoleInput').value.trim()
                })
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                statusEl.textContent = data.error || 'Could not generate career recommendations right now. Please retry.';
                return;
            }

            statusEl.textContent = 'Generated 3 personalized recommendations via ' + (data.provider || 'crewai') + '.';
            (data.recommendations || []).forEach((rec) => {
                const card = document.createElement('div');
                card.className = 'card';
                card.style.marginBottom = '0';

                const title = document.createElement('h2');
                title.textContent = rec.title + ' (' + rec.suitability_score + '%)';
                card.appendChild(title);

                const desc = document.createElement('p');
                desc.style.fontSize = '0.9rem';
                desc.textContent = rec.description || '';
                card.appendChild(desc);

                const timeline = document.createElement('div');
                timeline.className = 'badge';
                timeline.textContent = 'Timeline: ' + (rec.estimated_timeline || 'N/A');
                card.appendChild(timeline);

                const details = document.createElement('details');
                details.style.marginTop = '0.65rem';
                const summary = document.createElement('summary');
                summary.textContent = 'View Details & Roadmap';
                summary.style.cursor = 'pointer';
                summary.style.fontWeight = '600';
                details.appendChild(summary);

                const why = document.createElement('p');
                why.style.fontSize = '0.86rem';
                why.textContent = 'Why match: ' + (rec.why_match || '');
                details.appendChild(why);

                const missing = document.createElement('p');
                missing.style.fontSize = '0.86rem';
                missing.textContent = 'Missing skills: ' + ((rec.missing_skills || []).join(', ') || 'None');
                details.appendChild(missing);

                const steps = document.createElement('p');
                steps.style.fontSize = '0.86rem';
                steps.textContent = 'Next steps: ' + ((rec.next_steps || []).join(' • ') || 'Continue practicing');
                details.appendChild(steps);

                card.appendChild(details);
                gridEl.appendChild(card);
            });
        } catch (err) {
            statusEl.textContent = 'Career recommendation service is temporarily unavailable. Click to retry.';
        } finally {
            btn.disabled = false;
        }
    });

    document.getElementById('findInternshipsBtn').addEventListener('click', async () => {
        const btn = document.getElementById('findInternshipsBtn');
        const statusEl = document.getElementById('internshipStatus');
        const gridEl = document.getElementById('internshipGrid');
        btn.disabled = true;
        statusEl.textContent = 'Searching ChromaDB vector index for your top 5 internship matches...';
        gridEl.innerHTML = '';

        try {
            const res = await fetch('/candidate/cia/career/internships/match', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({
                    skills: initialRadar.labels,
                    education: 'MCA',
                    experience: 'Fresher',
                    preferred_roles: [document.getElementById('targetRoleInput').value.trim()]
                })
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                statusEl.textContent = data.error || 'ChromaDB internship matching is currently unavailable.';
                return;
            }

            const matches = data.matches || [];
            if (matches.length === 0) {
                statusEl.textContent = 'No matching internship roles found yet. Seed the ChromaDB collection first.';
                return;
            }

            statusEl.textContent = 'Showing top ' + matches.length + ' matches from ' + (data.total_roles_searched || matches.length) + ' indexed roles.';
            matches.forEach((m) => {
                const card = document.createElement('div');
                card.className = 'card';
                card.style.marginBottom = '0';

                const heading = document.createElement('h2');
                heading.textContent = '#' + m.rank + ' ' + m.role;
                card.appendChild(heading);

                const meta = document.createElement('div');
                meta.style.cssText = 'color: var(--muted); font-size: 0.85rem; margin-bottom: 0.5rem;';
                meta.textContent = m.company + ' • ' + m.work_mode + ' • ' + m.location + ' • ' + m.duration;
                card.appendChild(meta);

                const barWrap = document.createElement('div');
                barWrap.style.cssText = 'background: #efe5f6; border-radius: 999px; height: 10px; overflow: hidden; margin-bottom: 0.35rem;';
                const barFill = document.createElement('div');
                barFill.style.cssText = 'background: #5b2c6f; height: 100%; width: ' + Math.min(100, Math.max(0, m.match_percentage)) + '%;';
                barWrap.appendChild(barFill);
                card.appendChild(barWrap);

                const pct = document.createElement('div');
                pct.className = 'badge';
                pct.textContent = m.match_percentage + '% Match (Semantic: ' + m.semantic_similarity + '%) • ' + m.eligibility_status;
                card.appendChild(pct);

                const matched = document.createElement('p');
                matched.style.fontSize = '0.84rem';
                matched.textContent = 'Matching: ' + ((m.matching_skills || []).join(', ') || 'None');
                card.appendChild(matched);

                const missReq = document.createElement('p');
                missReq.style.fontSize = '0.84rem';
                missReq.textContent = 'Missing required: ' + ((m.missing_required_skills || []).join(', ') || 'None');
                card.appendChild(missReq);

                const missPref = document.createElement('p');
                missPref.style.fontSize = '0.84rem';
                missPref.textContent = 'Missing preferred: ' + ((m.missing_preferred_skills || []).join(', ') || 'None');
                card.appendChild(missPref);

                const details = document.createElement('details');
                const sum = document.createElement('summary');
                sum.textContent = 'Role Details & Learning Path';
                sum.style.cssText = 'cursor: pointer; font-weight: 600;';
                details.appendChild(sum);
                const learn = document.createElement('p');
                learn.style.fontSize = '0.84rem';
                learn.textContent = (m.learning_recommendations || []).join(' • ') || 'Ready to apply!';
                details.appendChild(learn);
                card.appendChild(details);

                gridEl.appendChild(card);
            });
        } catch (err) {
            statusEl.textContent = 'Internship matching service is unreachable. Please try again.';
        } finally {
            btn.disabled = false;
        }
    });

    // W9D5: LangGraph 8-Week Learning Path Generator
    if (window.mermaid) {
        mermaid.initialize({ startOnLoad: false, theme: 'default' });
    }
    let activeLearningPathId = null;

    function updateLpProgressUI(progress) {
        const wrap = document.getElementById('lpProgressWrap');
        const textEl = document.getElementById('lpProgressText');
        const barEl = document.getElementById('lpProgressBar');
        if (!progress) return;
        wrap.style.display = 'block';
        const pct = Math.min(100, Math.max(0, Number(progress.completion_percentage || 0)));
        textEl.textContent = pct + '% (' + (progress.completed_count || 0) + '/' + (progress.total_days || 0) + ' days)';
        barEl.style.width = pct + '%';
    }

    document.getElementById('learningPathForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('generateLpBtn');
        const statusEl = document.getElementById('lpStatus');
        const gapsWrap = document.getElementById('lpGapsWrap');
        const mermaidBox = document.getElementById('lpMermaidContainer');
        const mermaidFallback = document.getElementById('lpMermaidFallback');
        const weeksBox = document.getElementById('lpWeeksContainer');

        btn.disabled = true;
        statusEl.textContent = 'Running LangGraph workflow (5 Groq LLM nodes)...';
        gapsWrap.textContent = '';
        weeksBox.textContent = '';
        mermaidBox.style.display = 'none';
        mermaidFallback.style.display = 'none';

        try {
            const res = await fetch('/candidate/cia/career/learning-path/generate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({
                    career_goal: document.getElementById('lpGoalInput').value.trim(),
                    experience_level: document.getElementById('lpExpSelect').value,
                    daily_hours: parseFloat(document.getElementById('lpHoursInput').value || '2'),
                    current_skills: initialRadar.labels.map((name, i) => ({
                        name,
                        level: initialRadar.current[i] >= 80 ? 'Intermediate' : 'Beginner'
                    }))
                })
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                statusEl.textContent = data.error || 'Could not generate learning roadmap right now.';
                return;
            }

            const lp = data.learning_path;
            activeLearningPathId = lp.id;
            updateLpProgressUI(data.progress);
            statusEl.textContent = 'Generated ' + lp.duration_weeks + '-week roadmap for "' + lp.career_goal + '".';

            (lp.skill_gaps || []).forEach((gap) => {
                const badge = document.createElement('span');
                badge.className = 'badge';
                const label = typeof gap === 'string' ? gap : (gap.skill + ' (' + (gap.priority || 'Medium') + ')');
                badge.textContent = label;
                gapsWrap.appendChild(badge);
            });

            if (lp.mermaid_timeline) {
                mermaidFallback.textContent = lp.mermaid_timeline;
                if (window.mermaid && typeof mermaid.render === 'function') {
                    try {
                        const renderResult = await mermaid.render('lpMermaidSvg_' + Date.now(), lp.mermaid_timeline);
                        mermaidBox.innerHTML = renderResult.svg;
                        mermaidBox.style.display = 'block';
                    } catch (renderErr) {
                        mermaidFallback.style.display = 'block';
                    }
                } else {
                    mermaidFallback.style.display = 'block';
                }
            }

            const completedSet = new Set(lp.completed_days || []);
            (lp.weeks || []).forEach((wk) => {
                const details = document.createElement('details');
                details.style.cssText = 'border:1px solid var(--border); border-radius:8px; padding:0.65rem 0.85rem; margin-bottom:0.55rem; background:#fff;';
                if (wk.week === 1) details.open = true;

                const summary = document.createElement('summary');
                summary.style.cssText = 'cursor:pointer; font-weight:600; color:var(--plum);';
                summary.textContent = 'Week ' + wk.week + ': ' + (wk.title || '') + ' — ' + (wk.objective || '');
                details.appendChild(summary);

                const projectP = document.createElement('p');
                projectP.style.cssText = 'font-size:0.86rem; margin:0.45rem 0;';
                projectP.textContent = 'Mini-project: ' + (wk.project || 'N/A') + ' | Outcome: ' + (wk.expected_outcome || 'N/A');
                details.appendChild(projectP);

                (wk.days || []).forEach((day) => {
                    const dayKey = 'W' + wk.week + 'D' + day.day;
                    const row = document.createElement('label');
                    row.style.cssText = 'display:flex; gap:0.5rem; align-items:flex-start; font-size:0.84rem; padding:0.3rem 0; border-top:1px dashed #eadcf2; cursor:pointer;';

                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = completedSet.has(dayKey);
                    cb.addEventListener('change', async () => {
                        if (!activeLearningPathId) return;
                        try {
                            const pRes = await fetch('/candidate/cia/career/learning-path/' + activeLearningPathId + '/progress', {
                                method: 'PATCH',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                                },
                                body: JSON.stringify({ day_key: dayKey, completed: cb.checked })
                            });
                            const pData = await pRes.json();
                            if (pRes.ok && pData.success) {
                                updateLpProgressUI(pData.progress);
                            }
                        } catch (err) {
                            cb.checked = !cb.checked;
                        }
                    });

                    const textSpan = document.createElement('span');
                    textSpan.textContent = dayKey + ' — ' + (day.topic || '') + ': ' + (day.coding_task || day.objective || '') + ' (' + (day.estimated_hours || 2) + 'h)';
                    row.appendChild(cb);
                    row.appendChild(textSpan);
                    details.appendChild(row);
                });

                weeksBox.appendChild(details);
            });
        } catch (err) {
            statusEl.textContent = 'Learning path service is unreachable. Please retry.';
        } finally {
            btn.disabled = false;
        }
    });
</script>
</body>
</html>
