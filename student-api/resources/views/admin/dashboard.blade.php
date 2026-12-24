<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — CIA Career Intelligence Platform</title>
    <style>
        :root {
            --bg: #ffffff;
            --surface: #f8f9fb;
            --navy: #0f172a;
            --navy-soft: #1e293b;
            --text: #111827;
            --muted: #64748b;
            --border: #e2e8f0;
            --red: #dc2626;
            --red-dark: #b91c1c;
            --red-soft: #fef2f2;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: var(--surface);
            color: var(--text);
            line-height: 1.45;
        }
        .layout {
            display: flex;
            min-height: 100vh;
        }
        .sidebar {
            width: 245px;
            background: var(--navy);
            color: #f8fafc;
            padding: 1.25rem 1rem;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }
        .brand {
            font-size: 1.05rem;
            font-weight: 700;
            padding: 0.4rem 0.6rem 1.25rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            margin-bottom: 1rem;
        }
        .brand span {
            color: var(--red);
        }
        .nav-item {
            display: block;
            color: #cbd5e1;
            text-decoration: none;
            padding: 0.6rem 0.75rem;
            border-radius: 0.45rem;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 0.25rem;
        }
        .nav-item.active,
        .nav-item:hover {
            background: var(--navy-soft);
            color: #ffffff;
            border-left: 3px solid var(--red);
        }
        .main {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }
        .topbar {
            background: var(--bg);
            border-bottom: 1px solid var(--border);
            padding: 0.95rem 1.5rem;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
        }
        .topbar h1 {
            margin: 0;
            font-size: 1.3rem;
            color: var(--navy);
        }
        .admin-pill {
            background: var(--red-soft);
            color: var(--red-dark);
            border: 1px solid #fecaca;
            padding: 0.28rem 0.75rem;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .content {
            padding: 1.5rem;
            max-width: 1200px;
            width: 100%;
            margin: 0 auto;
        }
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .metric-card {
            background: var(--bg);
            border: 1px solid var(--border);
            border-top: 3px solid var(--red);
            border-radius: 0.65rem;
            padding: 1.15rem;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
        }
        .metric-label {
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .metric-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--navy);
            margin: 0.25rem 0;
        }
        .metric-sub {
            font-size: 0.8rem;
            color: var(--muted);
        }
        .panel-grid {
            display: grid;
            grid-template-columns: 1.25fr 1fr;
            gap: 1rem;
        }
        .panel {
            background: var(--bg);
            border: 1px solid var(--border);
            border-radius: 0.65rem;
            padding: 1.2rem;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.04);
            margin-bottom: 1rem;
        }
        .panel h2 {
            margin: 0 0 0.9rem;
            font-size: 1.05rem;
            color: var(--navy);
            border-bottom: 1px solid var(--border);
            padding-bottom: 0.55rem;
        }
        .skill-row {
            margin-bottom: 0.75rem;
        }
        .skill-head {
            display: flex;
            justify-content: space-between;
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 0.25rem;
        }
        .skill-bar-bg {
            background: #f1f5f9;
            border-radius: 999px;
            height: 10px;
            overflow: hidden;
        }
        .skill-bar-fill {
            background: var(--red);
            height: 100%;
            border-radius: 999px;
        }
        .table-wrap {
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.86rem;
        }
        th, td {
            text-align: left;
            padding: 0.55rem 0.6rem;
            border-bottom: 1px solid var(--border);
        }
        th {
            color: var(--muted);
            font-weight: 600;
            font-size: 0.78rem;
            text-transform: uppercase;
        }
        .status-badge {
            display: inline-block;
            padding: 0.15rem 0.5rem;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 600;
            background: #f1f5f9;
            color: var(--navy);
        }
        .status-active {
            background: var(--red-soft);
            color: var(--red-dark);
        }
        .empty-state {
            color: var(--muted);
            font-size: 0.9rem;
            padding: 1rem 0;
            text-align: center;
        }
        @media (max-width: 900px) {
            .layout { flex-direction: column; }
            .sidebar { width: 100%; }
            .panel-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="layout">
    <aside class="sidebar" aria-label="Admin Navigation">
        <div class="brand">CIA <span>Intelligence</span></div>
        <a href="{{ route('admin.dashboard') }}" class="nav-item active">Dashboard Overview</a>
        <a href="#skills" class="nav-item">Top Demanded Skills</a>
        <a href="#activity" class="nav-item">Recent Activity</a>
    </aside>

    <div class="main">
        <header class="topbar">
            <div>
                <h1>Admin Dashboard</h1>
                <div class="metric-sub">Platform metrics &amp; hiring skill demand</div>
            </div>
            <div class="admin-pill">
                Admin: {{ auth()->user()->name }}
            </div>
        </header>

        <main class="content">
            <section class="metrics-grid" aria-label="Key Platform Metrics">
                <div class="metric-card">
                    <div class="metric-label">Total Users (Job Seekers)</div>
                    <div class="metric-value">{{ number_format($total_users) }}</div>
                    <div class="metric-sub">Registered seeker accounts</div>
                </div>

                <div class="metric-card">
                    <div class="metric-label">Total Jobs</div>
                    <div class="metric-value">{{ number_format($total_jobs) }}</div>
                    <div class="metric-sub">
                        Active: {{ $active_jobs }} · Inactive: {{ $inactive_jobs }} · Expired: {{ $expired_jobs }}
                    </div>
                </div>

                <div class="metric-card">
                    <div class="metric-label">Total Matches</div>
                    <div class="metric-value">{{ number_format($total_matches) }}</div>
                    <div class="metric-sub">Unique seeker-to-job matches</div>
                </div>

                <div class="metric-card">
                    <div class="metric-label">Top Demanded Skill</div>
                    <div class="metric-value" style="font-size: 1.5rem;">
                        {{ count($top_skills) > 0 ? $top_skills[0]['name'] : 'None' }}
                    </div>
                    <div class="metric-sub">
                        @if(count($top_skills) > 0)
                            {{ $top_skills[0]['count'] }} job listing(s) ({{ $top_skills[0]['percentage'] }}%)
                        @else
                            No skill data yet
                        @endif
                    </div>
                </div>
            </section>

            <div class="panel-grid">
                <section class="panel" id="skills">
                    <h2>Top Demanded Skills</h2>
                    @if(count($top_skills) === 0)
                        <div class="empty-state">No job listings with required skills found yet.</div>
                    @else
                        @php $maxCount = max(array_column($top_skills, 'count')) ?: 1; @endphp
                        @foreach($top_skills as $index => $skill)
                            <div class="skill-row">
                                <div class="skill-head">
                                    <span>{{ $index + 1 }}. {{ $skill['name'] }}</span>
                                    <span>{{ $skill['count'] }} job listing(s) ({{ $skill['percentage'] }}%)</span>
                                </div>
                                <div class="skill-bar-bg">
                                    <div class="skill-bar-fill" style="width: {{ round(($skill['count'] / $maxCount) * 100, 1) }}%;"></div>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </section>

                <section class="panel" id="activity">
                    <h2>Recent Job Listings</h2>
                    @if($recent_jobs->isEmpty())
                        <div class="empty-state">No job listings recorded yet.</div>
                    @else
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Company</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($recent_jobs as $job)
                                        <tr>
                                            <td>{{ $job->title }}</td>
                                            <td>{{ $job->company ?? '—' }}</td>
                                            <td>
                                                <span class="status-badge {{ $job->status === 'active' ? 'status-active' : '' }}">
                                                    {{ ucfirst($job->status) }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>

            <section class="panel">
                <h2>Recent Matches</h2>
                @if($recent_matches->isEmpty())
                    <div class="empty-state">No job matches recorded yet.</div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Seeker</th>
                                    <th>Job Title</th>
                                    <th>Match Score</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($recent_matches as $match)
                                    <tr>
                                        <td>{{ $match->user?->name ?? 'Unknown' }}</td>
                                        <td>{{ $match->jobListing?->title ?? 'Deleted listing' }}</td>
                                        <td>{{ number_format((float) $match->match_score, 1) }}%</td>
                                        <td><span class="status-badge">{{ ucfirst($match->status) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </main>
    </div>
</div>
</body>
</html>
