import React, { useEffect, useState } from 'react';
import { api } from './api.js';

function QuestionCard({ q, selectable, selected, onToggleSelect, onApprove, onReject, onDelete, onSaveEdit }) {
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState({
    question: q.question,
    explanation: q.explanation,
    correctAnswer: q.correctAnswer,
    difficulty: q.difficulty,
    topic: q.topic,
  });

  const submitEdit = async (e) => {
    e.preventDefault();
    await onSaveEdit(q._id, draft);
    setEditing(false);
  };

  return (
    <div className="q-card">
      <div className="row" style={{ justifyContent: 'space-between', marginBottom: '0.45rem' }}>
        <div className="row">
          {selectable && (
            <input type="checkbox" checked={selected} onChange={() => onToggleSelect(q._id)} aria-label="Select question" />
          )}
          <span className={`badge badge-${q.approvalStatus}`}>{q.approvalStatus}</span>
          <span className="badge">{q.difficulty}</span>
          <span className="badge">{q.topic}</span>
          <span className="muted">v{q.version || 1}</span>
          {q.moodleQuestionId && <span className="badge">Moodle #{q.moodleQuestionId}</span>}
          {q.duplicateFlags?.length > 0 && (
            <span className="badge badge-warn">
              Possible duplicate ({q.duplicateFlags[0].matchType}: {Math.round(q.duplicateFlags[0].score * 100)}%)
            </span>
          )}
        </div>
      </div>

      {editing ? (
        <form onSubmit={submitEdit}>
          <div className="field">
            <label>Question</label>
            <textarea rows={2} value={draft.question} onChange={(e) => setDraft({ ...draft, question: e.target.value })} required />
          </div>
          <div className="form-grid">
            <div className="field">
              <label>Correct Option ID</label>
              <select value={draft.correctAnswer} onChange={(e) => setDraft({ ...draft, correctAnswer: e.target.value })}>
                {q.options.map((o) => (
                  <option key={o.id} value={o.id}>{o.id}</option>
                ))}
              </select>
            </div>
            <div className="field">
              <label>Difficulty</label>
              <select value={draft.difficulty} onChange={(e) => setDraft({ ...draft, difficulty: e.target.value })}>
                <option value="Easy">Easy</option>
                <option value="Medium">Medium</option>
                <option value="Hard">Hard</option>
              </select>
            </div>
            <div className="field">
              <label>Topic</label>
              <input value={draft.topic} onChange={(e) => setDraft({ ...draft, topic: e.target.value })} required />
            </div>
          </div>
          <div className="field">
            <label>Explanation</label>
            <textarea rows={2} value={draft.explanation} onChange={(e) => setDraft({ ...draft, explanation: e.target.value })} required />
          </div>
          <div className="row">
            <button type="submit" className="btn btn-plum btn-sm">Save Changes</button>
            <button type="button" className="btn btn-outline btn-sm" onClick={() => setEditing(false)}>Cancel</button>
          </div>
        </form>
      ) : (
        <>
          <div style={{ fontWeight: 600 }}>{q.question}</div>
          <ul className="q-options">
            {q.options.map((opt) => (
              <li key={opt.id} className={`q-option ${opt.id === q.correctAnswer ? 'correct' : ''}`}>
                <strong>{opt.id}.</strong> {opt.text}
                {opt.id === q.correctAnswer ? ' ✓' : ''}
              </li>
            ))}
          </ul>
          <div className="muted" style={{ marginBottom: '0.5rem' }}>
            <strong>Explanation:</strong> {q.explanation}
          </div>
          <div className="row">
            <button type="button" className="btn btn-outline btn-sm" onClick={() => setEditing(true)}>Edit</button>
            {q.approvalStatus !== 'approved' && (
              <button type="button" className="btn btn-plum btn-sm" onClick={() => onApprove(q._id)}>Approve</button>
            )}
            {q.approvalStatus !== 'rejected' && (
              <button type="button" className="btn btn-outline btn-sm" onClick={() => onReject(q._id)}>Reject</button>
            )}
            <button type="button" className="btn btn-danger btn-sm" onClick={() => onDelete(q._id)}>Delete</button>
          </div>
        </>
      )}
    </div>
  );
}

export default function App() {
  const [user, setUser] = useState(() => {
    try {
      return JSON.parse(localStorage.getItem('cynaris_quiz_user') || 'null');
    } catch {
      return null;
    }
  });
  const [authMode, setAuthMode] = useState('login');
  const [authForm, setAuthForm] = useState({ name: '', email: '', password: '', role: 'instructor' });
  const [tab, setTab] = useState('dashboard');
  const [notice, setNotice] = useState({ type: '', text: '' });
  const [busy, setBusy] = useState(false);

  const [stats, setStats] = useState({ totalCourses: 0, totalQuestions: 0, approvedQuestions: 0, pendingQuestions: 0, createdQuizzes: 0 });
  const [courses, setCourses] = useState([]);
  const [newCourse, setNewCourse] = useState({ title: '', code: '', description: '' });

  const [genForm, setGenForm] = useState({
    courseId: '',
    topic: '',
    content: '',
    questionCount: 5,
    difficulty: 'Mixed',
    optionCount: 4,
    language: 'English',
    file: null,
  });
  const [previewQuestions, setPreviewQuestions] = useState([]);

  const [bankQuestions, setBankQuestions] = useState([]);
  const [bankFilters, setBankFilters] = useState({ search: '', courseId: '', difficulty: '', approvalStatus: '' });
  const [selectedIds, setSelectedIds] = useState([]);

  const [moodleConfig, setMoodleConfig] = useState({ baseUrl: 'http://localhost:8000', token: '' });
  const [moodleCourses, setMoodleCourses] = useState([]);
  const [quizForm, setQuizForm] = useState({
    courseId: '',
    moodleCourseId: '',
    title: '',
    description: '',
    timeLimitMinutes: 10,
    maxAttempts: 1,
    passingGrade: 5,
    totalMarks: 10,
    categoryName: 'Cynaris AI Generated',
    shuffleAnswers: true,
  });
  const [quizRecords, setQuizRecords] = useState([]);

  const showError = (err) => setNotice({ type: 'error', text: err?.response?.data?.message || err?.message || 'Request failed.' });
  const showOk = (text) => setNotice({ type: 'success', text });

  const loadWorkspace = async () => {
    try {
      const [courseRes, statsRes, qRes, quizRes] = await Promise.all([
        api.get('/courses'),
        user?.role === 'instructor' ? api.get('/courses/stats/overview') : Promise.resolve({ data: { stats: {} } }),
        api.get('/questions', { params: { ...bankFilters, limit: 50 } }),
        user?.role === 'instructor' ? api.get('/moodle/quizzes') : Promise.resolve({ data: { quizzes: [] } }),
      ]);
      const loadedCourses = courseRes.data.courses || [];
      setCourses(loadedCourses);
      if (loadedCourses.length > 0 && !genForm.courseId) {
        setGenForm((f) => ({ ...f, courseId: loadedCourses[0]._id }));
        setQuizForm((f) => ({ ...f, courseId: loadedCourses[0]._id }));
      }
      setStats(statsRes.data.stats || {});
      setBankQuestions(qRes.data.questions || []);
      setQuizRecords(quizRes.data.quizzes || []);
    } catch (err) {
      showError(err);
    }
  };

  useEffect(() => {
    if (user) loadWorkspace();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user]);

  const handleAuth = async (e) => {
    e.preventDefault();
    setBusy(true);
    setNotice({ type: '', text: '' });
    try {
      const endpoint = authMode === 'login' ? '/auth/login' : '/auth/register';
      const { data } = await api.post(endpoint, authForm);
      localStorage.setItem('cynaris_quiz_token', data.token);
      localStorage.setItem('cynaris_quiz_user', JSON.stringify(data.user));
      setUser(data.user);
    } catch (err) {
      showError(err);
    } finally {
      setBusy(false);
    }
  };

  const handleLogout = () => {
    localStorage.removeItem('cynaris_quiz_token');
    localStorage.removeItem('cynaris_quiz_user');
    setUser(null);
  };

  const handleCreateCourse = async (e) => {
    e.preventDefault();
    setBusy(true);
    try {
      await api.post('/courses', newCourse);
      setNewCourse({ title: '', code: '', description: '' });
      showOk('Course created.');
      await loadWorkspace();
    } catch (err) {
      showError(err);
    } finally {
      setBusy(false);
    }
  };

  const handleGenerate = async (e) => {
    e.preventDefault();
    setBusy(true);
    setNotice({ type: '', text: '' });
    try {
      const fd = new FormData();
      Object.entries(genForm).forEach(([k, v]) => {
        if (k === 'file' && v) fd.append('file', v);
        else if (k !== 'file') fd.append(k, String(v));
      });
      const { data } = await api.post('/ai-quiz/generate', fd);
      setPreviewQuestions(data.questions || []);
      showOk(`Generated ${data.job.generatedCount}/${data.job.requestedCount} validated MCQs.`);
      setTab('preview');
      await loadWorkspace();
    } catch (err) {
      showError(err);
    } finally {
      setBusy(false);
    }
  };

  const updateQuestionStatus = async (id, status) => {
    try {
      const { data } = await api.post('/questions/approve', { id, status });
      setPreviewQuestions((list) => list.map((q) => (q._id === id ? data.question : q)));
      showOk(`Question marked as ${status}.`);
      await loadWorkspace();
    } catch (err) {
      showError(err);
    }
  };

  const saveQuestionEdit = async (id, draft) => {
    try {
      const { data } = await api.put(`/questions/${id}`, draft);
      setPreviewQuestions((list) => list.map((q) => (q._id === id ? data.question : q)));
      showOk('Question updated.');
      await loadWorkspace();
    } catch (err) {
      showError(err);
    }
  };

  const deleteQuestion = async (id) => {
    try {
      await api.delete(`/questions/${id}`);
      setPreviewQuestions((list) => list.filter((q) => q._id !== id));
      setSelectedIds((ids) => ids.filter((x) => x !== id));
      showOk('Question deleted.');
      await loadWorkspace();
    } catch (err) {
      showError(err);
    }
  };

  const toggleSelect = (id) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const handleBulk = async (action) => {
    if (selectedIds.length === 0) return;
    try {
      await api.post(action === 'approve' ? '/questions/bulk-approve' : '/questions/bulk-delete', { ids: selectedIds });
      setSelectedIds([]);
      showOk(action === 'approve' ? 'Selected questions approved.' : 'Selected questions deleted.');
      await loadWorkspace();
    } catch (err) {
      showError(err);
    }
  };

  const handleConnectMoodle = async (e) => {
    e.preventDefault();
    setBusy(true);
    try {
      const { data } = await api.post('/moodle/connect', moodleConfig);
      setMoodleCourses(data.courses || []);
      if (data.courses?.length > 0 && !quizForm.moodleCourseId) {
        setQuizForm((f) => ({ ...f, moodleCourseId: String(data.courses[0].id) }));
      }
      showOk(`Connected to Moodle (${data.courseCount} courses available).`);
    } catch (err) {
      showError(err);
    } finally {
      setBusy(false);
    }
  };

  const handleCreateMoodleQuiz = async (e) => {
    e.preventDefault();
    const approvedSelected = bankQuestions
      .filter((q) => selectedIds.includes(q._id) && q.approvalStatus === 'approved')
      .map((q) => q._id);
    if (approvedSelected.length === 0) {
      showError(new Error('Select at least one APPROVED question from the Question Bank.'));
      return;
    }
    setBusy(true);
    try {
      const { data } = await api.post('/moodle/quizzes/create', {
        ...quizForm,
        moodleCourseId: Number(quizForm.moodleCourseId),
        timeLimitMinutes: Number(quizForm.timeLimitMinutes),
        maxAttempts: Number(quizForm.maxAttempts),
        passingGrade: Number(quizForm.passingGrade),
        totalMarks: Number(quizForm.totalMarks),
        questionIds: approvedSelected,
      });
      showOk(`Moodle quiz created: ${data.moodle.title} (${data.moodle.questionCount} questions).`);
      await loadWorkspace();
    } catch (err) {
      showError(err);
    } finally {
      setBusy(false);
    }
  };

  if (!user) {
    return (
      <div className="auth-wrap">
        <div className="card">
          <h2>Cynaris AI Quiz Generator</h2>
          <p className="muted">Sign in to generate validated MCQs and publish Moodle quizzes.</p>
          {notice.text && <div className={`alert alert-${notice.type}`}>{notice.text}</div>}
          <form onSubmit={handleAuth}>
            {authMode === 'register' && (
              <div className="field">
                <label>Full Name</label>
                <input value={authForm.name} onChange={(e) => setAuthForm({ ...authForm, name: e.target.value })} required />
              </div>
            )}
            <div className="field">
              <label>Email</label>
              <input type="email" value={authForm.email} onChange={(e) => setAuthForm({ ...authForm, email: e.target.value })} required />
            </div>
            <div className="field">
              <label>Password</label>
              <input type="password" value={authForm.password} onChange={(e) => setAuthForm({ ...authForm, password: e.target.value })} required minLength={8} />
            </div>
            <button type="submit" className="btn btn-plum" style={{ width: '100%' }} disabled={busy}>
              {busy ? 'Please wait...' : authMode === 'login' ? 'Sign In' : 'Create Account'}
            </button>
          </form>
          <p className="muted" style={{ marginTop: '0.85rem', textAlign: 'center' }}>
            <button type="button" className="btn btn-outline btn-sm" onClick={() => setAuthMode(authMode === 'login' ? 'register' : 'login')}>
              {authMode === 'login' ? 'Need an account? Register' : 'Already have an account? Sign In'}
            </button>
          </p>
        </div>
      </div>
    );
  }

  return (
    <div className="app-shell">
      <header className="topbar">
        <div className="brand">Cynaris AI Quiz Generator <span>Groq LLM + Moodle REST Bridge</span></div>
        <div className="row">
          <span style={{ fontSize: '0.88rem' }}>{user.name} ({user.role})</span>
          <button type="button" className="btn btn-outline btn-sm" onClick={handleLogout}>Sign Out</button>
        </div>
      </header>

      <nav className="nav-tabs">
        {[
          ['dashboard', 'Dashboard'],
          ['generate', 'AI Quiz Generator'],
          ['preview', `Question Preview (${previewQuestions.length})`],
          ['bank', `Question Bank (${bankQuestions.length})`],
          ['moodle', 'Moodle Quiz Creator'],
        ].map(([key, label]) => (
          <button key={key} type="button" className={`nav-tab ${tab === key ? 'active' : ''}`} onClick={() => setTab(key)}>
            {label}
          </button>
        ))}
      </nav>

      <main className="main-content">
        {notice.text && <div className={`alert alert-${notice.type}`}>{notice.text}</div>}

        {tab === 'dashboard' && (
          <>
            <div className="kpi-grid">
              <div className="kpi-card"><div className="kpi-label">Total Courses</div><div className="kpi-value">{stats.totalCourses || 0}</div></div>
              <div className="kpi-card"><div className="kpi-label">Generated Questions</div><div className="kpi-value">{stats.totalQuestions || 0}</div></div>
              <div className="kpi-card"><div className="kpi-label">Approved Questions</div><div className="kpi-value">{stats.approvedQuestions || 0}</div></div>
              <div className="kpi-card"><div className="kpi-label">Pending Review</div><div className="kpi-value">{stats.pendingQuestions || 0}</div></div>
              <div className="kpi-card"><div className="kpi-label">Created Quizzes</div><div className="kpi-value">{stats.createdQuizzes || 0}</div></div>
            </div>

            <div className="card">
              <h3>Create Course</h3>
              <form onSubmit={handleCreateCourse} className="form-grid">
                <div className="field"><label>Title</label><input value={newCourse.title} onChange={(e) => setNewCourse({ ...newCourse, title: e.target.value })} placeholder="Python Programming" required /></div>
                <div className="field"><label>Code</label><input value={newCourse.code} onChange={(e) => setNewCourse({ ...newCourse, code: e.target.value })} placeholder="PY-101" required /></div>
                <div className="field"><label>Description</label><input value={newCourse.description} onChange={(e) => setNewCourse({ ...newCourse, description: e.target.value })} placeholder="Core Python fundamentals" /></div>
                <div className="field" style={{ justifyContent: 'flex-end' }}><button type="submit" className="btn btn-plum" disabled={busy}>Add Course</button></div>
              </form>
            </div>
          </>
        )}

        {tab === 'generate' && (
          <div className="card">
            <h2>Generate MCQs from Course Content</h2>
            <form onSubmit={handleGenerate}>
              <div className="form-grid">
                <div className="field">
                  <label>Course</label>
                  <select value={genForm.courseId} onChange={(e) => setGenForm({ ...genForm, courseId: e.target.value })} required>
                    <option value="">Select a course...</option>
                    {courses.map((c) => <option key={c._id} value={c._id}>{c.title} ({c.code})</option>)}
                  </select>
                </div>
                <div className="field"><label>Topic / Chapter</label><input value={genForm.topic} onChange={(e) => setGenForm({ ...genForm, topic: e.target.value })} placeholder="Functions" required /></div>
                <div className="field"><label>Number of Questions</label><input type="number" min={1} max={20} value={genForm.questionCount} onChange={(e) => setGenForm({ ...genForm, questionCount: e.target.value })} /></div>
                <div className="field">
                  <label>Difficulty</label>
                  <select value={genForm.difficulty} onChange={(e) => setGenForm({ ...genForm, difficulty: e.target.value })}>
                    <option>Easy</option><option>Medium</option><option>Hard</option><option>Mixed</option>
                  </select>
                </div>
                <div className="field"><label>Options per Question</label><input type="number" min={2} max={6} value={genForm.optionCount} onChange={(e) => setGenForm({ ...genForm, optionCount: e.target.value })} /></div>
                <div className="field"><label>Language</label><input value={genForm.language} onChange={(e) => setGenForm({ ...genForm, language: e.target.value })} /></div>
              </div>
              <div className="field">
                <label>Learning Content / Notes</label>
                <textarea rows={6} value={genForm.content} onChange={(e) => setGenForm({ ...genForm, content: e.target.value })} placeholder="Paste lesson text, syllabus description, or study notes..." />
              </div>
              <div className="field">
                <label>Or Upload PDF / TXT Notes (max 5MB)</label>
                <input type="file" accept=".pdf,.txt,application/pdf,text/plain" onChange={(e) => setGenForm({ ...genForm, file: e.target.files?.[0] || null })} />
              </div>
              <button type="submit" className="btn btn-plum" disabled={busy}>
                {busy ? 'Generating with Groq AI...' : 'Generate Questions'}
              </button>
            </form>
          </div>
        )}

        {tab === 'preview' && (
          <div className="card">
            <h2>Generated Question Preview</h2>
            {previewQuestions.length === 0 ? (
              <p className="muted">No freshly generated questions yet. Use AI Quiz Generator to create a batch.</p>
            ) : (
              previewQuestions.map((q) => (
                <QuestionCard
                  key={q._id}
                  q={q}
                  onApprove={(id) => updateQuestionStatus(id, 'approved')}
                  onReject={(id) => updateQuestionStatus(id, 'rejected')}
                  onDelete={deleteQuestion}
                  onSaveEdit={saveQuestionEdit}
                />
              ))
            )}
          </div>
        )}

        {tab === 'bank' && (
          <div className="card">
            <div className="row" style={{ justifyContent: 'space-between', marginBottom: '0.75rem' }}>
              <h2 style={{ margin: 0 }}>Question Bank</h2>
              <div className="row">
                <button type="button" className="btn btn-plum btn-sm" onClick={() => handleBulk('approve')} disabled={selectedIds.length === 0}>
                  Bulk Approve ({selectedIds.length})
                </button>
                <button type="button" className="btn btn-danger btn-sm" onClick={() => handleBulk('delete')} disabled={selectedIds.length === 0}>
                  Bulk Delete
                </button>
              </div>
            </div>
            <div className="form-grid" style={{ marginBottom: '0.85rem' }}>
              <input placeholder="Search questions..." value={bankFilters.search} onChange={(e) => setBankFilters({ ...bankFilters, search: e.target.value })} />
              <select value={bankFilters.difficulty} onChange={(e) => setBankFilters({ ...bankFilters, difficulty: e.target.value })}>
                <option value="">All difficulties</option><option>Easy</option><option>Medium</option><option>Hard</option>
              </select>
              <select value={bankFilters.approvalStatus} onChange={(e) => setBankFilters({ ...bankFilters, approvalStatus: e.target.value })}>
                <option value="">All statuses</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option>
              </select>
              <button type="button" className="btn btn-outline" onClick={loadWorkspace}>Apply Filters</button>
            </div>
            {bankQuestions.length === 0 ? (
              <p className="muted">No questions match your filters.</p>
            ) : (
              bankQuestions.map((q) => (
                <QuestionCard
                  key={q._id}
                  q={q}
                  selectable
                  selected={selectedIds.includes(q._id)}
                  onToggleSelect={toggleSelect}
                  onApprove={(id) => updateQuestionStatus(id, 'approved')}
                  onReject={(id) => updateQuestionStatus(id, 'rejected')}
                  onDelete={deleteQuestion}
                  onSaveEdit={saveQuestionEdit}
                />
              ))
            )}
          </div>
        )}

        {tab === 'moodle' && (
          <>
            <div className="card">
              <h2>1. Connect to Moodle REST Bridge</h2>
              <form onSubmit={handleConnectMoodle} className="form-grid">
                <div className="field"><label>Moodle Base URL</label><input value={moodleConfig.baseUrl} onChange={(e) => setMoodleConfig({ ...moodleConfig, baseUrl: e.target.value })} required /></div>
                <div className="field"><label>Web Service Token (optional if set in .env)</label><input type="password" value={moodleConfig.token} onChange={(e) => setMoodleConfig({ ...moodleConfig, token: e.target.value })} placeholder="Stored server-side only" /></div>
                <div className="field" style={{ justifyContent: 'flex-end' }}><button type="submit" className="btn btn-plum" disabled={busy}>Connect & Load Courses</button></div>
              </form>
            </div>

            <div className="card">
              <h2>2. Create Moodle Quiz from Approved Questions ({selectedIds.length} selected)</h2>
              <form onSubmit={handleCreateMoodleQuiz} className="form-grid">
                <div className="field">
                  <label>Local Course</label>
                  <select value={quizForm.courseId} onChange={(e) => setQuizForm({ ...quizForm, courseId: e.target.value })} required>
                    <option value="">Select local course</option>
                    {courses.map((c) => <option key={c._id} value={c._id}>{c.title}</option>)}
                  </select>
                </div>
                <div className="field">
                  <label>Moodle Course</label>
                  {moodleCourses.length > 0 ? (
                    <select value={quizForm.moodleCourseId} onChange={(e) => setQuizForm({ ...quizForm, moodleCourseId: e.target.value })} required>
                      {moodleCourses.map((c) => <option key={c.id} value={c.id}>{c.fullname} (#{c.id})</option>)}
                    </select>
                  ) : (
                    <input type="number" placeholder="Moodle Course ID (e.g. 2)" value={quizForm.moodleCourseId} onChange={(e) => setQuizForm({ ...quizForm, moodleCourseId: e.target.value })} required />
                  )}
                </div>
                <div className="field"><label>Quiz Title</label><input value={quizForm.title} onChange={(e) => setQuizForm({ ...quizForm, title: e.target.value })} placeholder="Python Functions Quiz" required /></div>
                <div className="field"><label>Category Name</label><input value={quizForm.categoryName} onChange={(e) => setQuizForm({ ...quizForm, categoryName: e.target.value })} /></div>
                <div className="field"><label>Time Limit (min)</label><input type="number" min={1} value={quizForm.timeLimitMinutes} onChange={(e) => setQuizForm({ ...quizForm, timeLimitMinutes: e.target.value })} /></div>
                <div className="field"><label>Max Attempts</label><input type="number" min={0} value={quizForm.maxAttempts} onChange={(e) => setQuizForm({ ...quizForm, maxAttempts: e.target.value })} /></div>
                <div className="field"><label>Total Marks</label><input type="number" min={1} value={quizForm.totalMarks} onChange={(e) => setQuizForm({ ...quizForm, totalMarks: e.target.value })} /></div>
                <div className="field"><label>Passing Grade</label><input type="number" min={0} value={quizForm.passingGrade} onChange={(e) => setQuizForm({ ...quizForm, passingGrade: e.target.value })} /></div>
              </form>
              <button type="submit" className="btn btn-plum" onClick={handleCreateMoodleQuiz} disabled={busy}>
                {busy ? 'Importing & Creating Quiz...' : 'Import Questions & Create Moodle Quiz'}
              </button>
            </div>

            <div className="card">
              <h3>Created Moodle Quizzes</h3>
              {quizRecords.length === 0 ? (
                <p className="muted">No Moodle quizzes created yet.</p>
              ) : (
                quizRecords.map((qr) => (
                  <div key={qr._id} className="q-card row" style={{ justifyContent: 'space-between' }}>
                    <div>
                      <strong>{qr.title}</strong>
                      <div className="muted">Quiz #{qr.moodleQuizId} · {qr.moodleQuestionIds?.length || 0} questions · {Math.round((qr.timeLimitSeconds || 0) / 60)} min</div>
                    </div>
                    <a href={qr.moodleQuizUrl} target="_blank" rel="noreferrer" className="btn btn-outline btn-sm">Open in Moodle</a>
                  </div>
                ))
              )}
            </div>
          </>
        )}
      </main>
    </div>
  );
}
