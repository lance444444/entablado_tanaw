import { useEffect, useState } from 'react'
import { api } from './api.js'


const isStaging = window.location.hostname.includes('-dev.')
const msg = (e) => (e.data?.errors ? Object.values(e.data.errors).join(' · ') : e.message)
const PS = ['planning', 'in_rehearsal', 'showing', 'finished']
const RS = ['scheduled', 'completed', 'cancelled']
const AS = ['present', 'late', 'absent', 'excused']
const nice = (k) => { const s = k.replace(/_/g, ' '); return s[0].toUpperCase() + s.slice(1) }
const fieldLabel = (name) => ({ production_id: 'Production title', scene_id: 'Scene' }[name] || nice(name))

const RES = {
  rehearsals: { file: 'rehearsals.php', title: 'Rehearsals', server: 1, check: 1,
    hint: 'Pick a scene and a time. The system checks every actor needed before it saves.',
    cols: ['production_title', 'scene_title', 'rehearsal_date', 'start_time', 'end_time', 'location', 'status'],
    fields: [{ n: 'scene_id', ref: 'scenes' }, { n: 'rehearsal_date', t: 'date' }, { n: 'start_time', t: 'time' }, { n: 'end_time', t: 'time' }, { n: 'location' }, { n: 'status', opts: RS }] },
  productions: { file: 'productions.php', title: 'Productions', hint: 'Plays and shows the guild is working on.',
    cols: ['title', 'status', 'scene_count'],
    fields: [{ n: 'title' }, { n: 'description', t: 'textarea', opt: 1 }, { n: 'status', opts: PS }] },
  scenes: { file: 'scenes.php', title: 'Scenes', hint: 'Choose which cast roles are needed in each scene.',
    cols: ['production_title', 'scene_number', 'title', 'cast'],
    fields: [{ n: 'production_id', ref: 'productions' }, { n: 'scene_number', t: 'number', opt: 1 }, { n: 'title' }, { n: 'description', t: 'textarea', opt: 1 }, { n: 'cast_assignment_ids', t: 'castpick' }] },
  cast: { file: 'cast_assignments.php', title: 'Casting', hint: 'Which actor plays which role.',
    cols: ['production_title', 'role_name', 'actor_name'],
    fields: [{ n: 'production_id', ref: 'productions' }, { n: 'user_id', ref: 'users' }, { n: 'role_name' }] },
  users: { file: 'users.php', title: 'Accounts', hint: 'Create cast members and deactivate accounts.',
    cols: ['name', 'email', 'role', 'status'],
    fields: [{ n: 'name' }, { n: 'email', t: 'email' }, { n: 'password', t: 'password' }, { n: 'role', opts: ['cast', 'director'] }, { n: 'status', opts: ['active', 'inactive'] }] },
  unavail: { file: 'unavailability.php', title: 'My unavailable times', hint: 'Tell the director when you cannot rehearse.',
    cols: ['unavailable_date', 'start_time', 'end_time', 'reason'],
    fields: [{ n: 'unavailable_date', t: 'date' }, { n: 'start_time', t: 'time' }, { n: 'end_time', t: 'time' }, { n: 'reason', opt: 1 }] },
}
const REFS = { productions: 'productions.php', users: 'users.php?role=cast&status=active', scenes: 'scenes.php', cast: 'cast_assignments.php' }
const refLabel = { productions: (o) => o.title, users: (o) => o.name, scenes: (o) => `${o.production_title} · Scene ${o.scene_number}: ${o.title}` }
const NAV = {
  director: [['rehearsals', 'Rehearsals'], ['attendance', 'Attendance'], ['productions', 'Productions'], ['scenes', 'Scenes'], ['cast', 'Casting'], ['users', 'Accounts']],
  cast: [['rehearsals', 'My rehearsals'], ['attendance', 'My attendance'], ['unavail', 'Unavailable times']],
}

function Cell({ row, k }) {
  const v = row[k]
  if (k === 'cast') return (v || []).map((c) => c.role_name).join(', ') || '—'
  if (k === 'status') return <span className={`pill ${v}`}>{String(v).replace('_', ' ')}</span>
  if (typeof v === 'string' && /^\d\d:\d\d:\d\d$/.test(v)) return v.slice(0, 5)
  return v ?? '—'
}

function Field({ f, form, set, refs }) {
  const v = form[f.n] ?? ''
  const on = (e) => set(f.n, e.target.value)
  if (f.opts) return <select value={v} onChange={on}>{f.opts.map((o) => <option key={o} value={o}>{nice(o)}</option>)}</select>
  if (f.ref) return (
    <select value={v} onChange={on}><option value="">{f.ref === 'productions' ? 'Choose a production title…' : 'Choose…'}</option>
      {(refs[f.ref] || []).map((o) => <option key={o.id} value={o.id}>{refLabel[f.ref](o)}</option>)}
    </select>)
  if (f.t === 'textarea') return <textarea rows="3" value={v} onChange={on} />
  if (f.t === 'castpick') {
    const list = (refs.cast || []).filter((c) => String(c.production_id) === String(form.production_id))
    if (!list.length) return <p className="muted">Choose a production that already has cast roles.</p>
    return <div className="picks">{list.map((c) => (
      <label key={c.id} className="pick"><input type="checkbox" checked={v.includes(c.id)}
        onChange={(e) => set(f.n, e.target.checked ? [...v, c.id] : v.filter((x) => x !== c.id))} />
        {c.role_name} <small>{c.actor_name}</small></label>))}</div>
  }
  return <input type={f.t || 'text'} value={v} onChange={on} placeholder={f.t === 'password' ? 'At least 8 characters' : ''} />
}

function Resource({ k, me, notify }) {
  const cfg = RES[k]
  const canEdit = !(k === 'rehearsals' && me.role !== 'director')
  const [rows, setRows] = useState(null)
  const [refs, setRefs] = useState({})
  const [form, setForm] = useState(null)
  const [editId, setEditId] = useState(null)
  const [q, setQ] = useState('')
  const [applied, setApplied] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [pages, setPages] = useState(1)
  const [avail, setAvail] = useState(null)

  async function load() {
    try {
      if (cfg.server) {
        const d = await api.get(`${cfg.file}?per_page=20&page=${page}&q=${encodeURIComponent(applied)}${status ? `&status=${status}` : ''}`)
        setRows(d.data); setPages(d.total_pages)
      } else setRows(await api.get(cfg.file))
    } catch (e) { notify(msg(e), 'bad'); setRows([]) }
  }
  useEffect(() => { load() }, [page, status, applied])
  useEffect(() => {
    if (!canEdit) return
    const need = new Set(cfg.fields.flatMap((f) => (f.ref ? [f.ref] : f.t === 'castpick' ? ['cast'] : [])))
    need.forEach((r) => api.get(REFS[r]).then((d) => setRefs((x) => ({ ...x, [r]: d }))).catch(() => {}))
  }, [])
  useEffect(() => {
    if (!cfg.check || !form) return
    const { scene_id: s, rehearsal_date: d, start_time: a, end_time: b } = form
    if (!s || !d || !a || !b || b <= a) { setAvail(null); return }
    const t = setTimeout(() => api.get(`availability.php?scene_id=${s}&rehearsal_date=${d}&start_time=${a}&end_time=${b}`).then(setAvail).catch(() => setAvail(null)), 300)
    return () => clearTimeout(t)
  }, [form?.scene_id, form?.rehearsal_date, form?.start_time, form?.end_time])

  const set = (n, v) => setForm((f) => ({ ...f, [n]: v }))
  function open(row) {
    const f = {}
    cfg.fields.forEach((x) => {
      let v = row ? row[x.n] : ''
      if (x.t === 'time' && v) v = String(v).slice(0, 5)
      if (x.t === 'castpick') v = row ? (row.cast || []).map((c) => c.cast_assignment_id) : []
      if (x.opts && !row) v = x.opts[0]
      f[x.n] = v ?? ''
    })
    setForm(f); setEditId(row ? row.id : null); setAvail(null)
  }
  async function submit(e) {
    e.preventDefault()
    const body = {}
    cfg.fields.forEach((x) => {
      let v = form[x.n]
      if (x.t === 'castpick') { body[x.n] = v.map(Number); return }
      if (v === '' || v == null) { if (x.opt || (x.t === 'password' && editId)) return }
      if ((x.t === 'number' || x.ref) && v !== '') v = Number(v)
      body[x.n] = v
    })
    try {
      if (editId) await api.put(`${cfg.file}?id=${editId}`, body); else await api.post(cfg.file, body)
      notify(editId ? 'Changes saved' : 'Added', 'ok'); setForm(null); load()
    } catch (err) { notify(msg(err), 'bad') }
  }
  async function remove(id) {
    if (!confirm('Delete this record?')) return
    try { await api.del(`${cfg.file}?id=${id}`); notify('Deleted', 'ok'); load() } catch (e) { notify(msg(e), 'bad') }
  }

  const needle = applied.toLowerCase()
  const filtered = !rows ? [] : cfg.server || !needle ? rows : rows.filter((r) => JSON.stringify(r).toLowerCase().includes(needle))
  const totalPages = cfg.server ? pages : Math.max(1, Math.ceil(filtered.length / 20))
  const shown = cfg.server ? filtered : filtered.slice((page - 1) * 20, page * 20)

  return (
    <section>
      <header className="head">
        <div><h2>{cfg.title}</h2><p className="muted">{cfg.hint}</p></div>
        {canEdit && <button className="btn" onClick={() => open(null)}>Add new</button>}
      </header>

      {form && (
        <form className="panel form" onSubmit={submit}>
          <h3>{editId ? 'Edit record' : 'New record'}</h3>
          <div className="grid">
            {cfg.fields.map((f) => (
              <label key={f.n} className={f.t === 'textarea' || f.t === 'castpick' ? 'wide' : ''}>{fieldLabel(f.n)}
                <Field f={f} form={form} set={set} refs={refs} /></label>))}
          </div>
          {cfg.check && avail && (
            <div className={`verdict ${avail.all_available ? 'ok' : 'bad'}`}>
              <b>{avail.all_available ? 'Everyone needed is free.' : 'This time will be refused.'}</b>
              <div>{avail.actors.map((a) => (
                <span key={a.user_id} className={`chip ${a.available ? 'ok' : 'bad'}`}>{a.actor_name} · {a.role_name} · {a.available ? 'free' : `busy ${a.conflict.start_time.slice(0, 5)}–${a.conflict.end_time.slice(0, 5)}`}</span>))}</div>
            </div>)}
          <div className="actions"><button className="btn">{editId ? 'Save changes' : 'Add'}</button>
            <button type="button" className="btn ghost" onClick={() => setForm(null)}>Cancel</button></div>
        </form>)}

      <div className="panel">
        <form className="tools" onSubmit={(e) => { e.preventDefault(); setPage(1); setApplied(q) }}>
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search…" />
          {cfg.server && <select value={status} onChange={(e) => { setPage(1); setStatus(e.target.value) }}>
            <option value="">Any status</option>{RS.map((s) => <option key={s} value={s}>{nice(s)}</option>)}</select>}
          <button className="btn ghost">Search</button>
        </form>
        {rows === null ? <p className="muted">Loading…</p> : !shown.length ? <p className="muted empty">Nothing found. {canEdit ? 'Add the first record above.' : ''}</p> : (
          <div className="scroll"><table>
            <thead><tr>{cfg.cols.map((c) => <th key={c}>{nice(c)}</th>)}{canEdit && <th />}</tr></thead>
            <tbody>{shown.map((r) => (
              <tr key={r.id}>{cfg.cols.map((c) => <td key={c}><Cell row={r} k={c} /></td>)}
                {canEdit && <td className="actions"><button className="btn ghost sm" onClick={() => { open(r); window.scrollTo(0, 0) }}>Edit</button>
                  <button className="btn danger sm" onClick={() => remove(r.id)}>Delete</button></td>}</tr>))}</tbody>
          </table></div>)}
        {totalPages > 1 && <div className="pager">
          <button className="btn ghost sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
          <span>Page {page} of {totalPages}</span>
          <button className="btn ghost sm" disabled={page >= totalPages} onClick={() => setPage(page + 1)}>Next</button></div>}
      </div>
    </section>)
}

function Attendance({ me, notify }) {
  const dir = me.role === 'director'
  const [list, setList] = useState([])
  const [rid, setRid] = useState('')
  const [recs, setRecs] = useState(null)
  useEffect(() => { api.get('rehearsals.php?per_page=100').then((d) => setList(d.data)).catch((e) => notify(msg(e), 'bad')) }, [])
  useEffect(() => {
    if (!rid) { setRecs(null); return }
    api.get(`attendance.php?rehearsal_id=${rid}`).then((d) => setRecs(d.records)).catch((e) => { notify(msg(e), 'bad'); setRecs(null) })
  }, [rid])
  const mark = (uid, s) => setRecs((r) => r.map((x) => (x.user_id === uid ? { ...x, attendance_status: s } : x)))
  async function save() {
    try {
      const d = await api.post('attendance.php', { rehearsal_id: Number(rid), records: recs.filter((r) => r.attendance_status).map((r) => ({ user_id: r.user_id, status: r.attendance_status })) })
      setRecs(d.records); notify('Attendance saved', 'ok')
    } catch (e) { notify(msg(e), 'bad') }
  }
  return (
    <section>
      <header className="head"><div><h2>{dir ? 'Attendance' : 'My attendance'}</h2>
        <p className="muted">{dir ? 'Record who showed up for each rehearsal.' : 'See how you were marked for each rehearsal.'}</p></div></header>
      <div className="panel">
        <label>Rehearsal<select value={rid} onChange={(e) => setRid(e.target.value)}>
          <option value="">Choose a rehearsal…</option>
          {list.map((r) => <option key={r.id} value={r.id}>{r.rehearsal_date} · {r.production_title}: {r.scene_title}</option>)}</select></label>
        {recs && <div className="roll">{recs.map((r) => (
          <div key={r.user_id} className="actor"><span><b>{r.actor_name}</b> <small>as {r.role_name}</small></span>
            {dir ? <span className="seg">{AS.map((s) => <button key={s} type="button" className={r.attendance_status === s ? `on ${s}` : ''} onClick={() => mark(r.user_id, s)}>{nice(s)}</button>)}</span>
              : <span className={`pill ${r.attendance_status || 'none'}`}>{r.attendance_status || 'not recorded'}</span>}</div>))}
          {dir && <div className="actions"><button className="btn" onClick={save}>Save attendance</button></div>}</div>}
      </div>
    </section>)
}

function Login({ onLogin }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [err, setErr] = useState('')
  async function go(e) {
    e.preventDefault()
    try { setErr(''); onLogin(await api.post('login.php', { email, password })) } catch (x) { setErr(x.message) }
  }
  return (
    <main className="gate">
      <form className="panel login" onSubmit={go}>
        <img className="logo" src="/theater-logo.png" alt="EntabladoTanaw logo" />
        <h1>EntabladoTanaw</h1>
        <p className="muted">Rehearsal control for the TCC theater guild. Log in to see the schedule.</p>
        <label>Email<input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoFocus /></label>
        <label>Password<input type="password" value={password} onChange={(e) => setPassword(e.target.value)} /></label>
        {err && <p className="error">{err}</p>}
        <button className="btn">Log in</button>
        <p className="login-note">Email:Admin@entabladotanaw.test Pass:password123</p>
        <p className="login-note">Emai:maria@entabladotanaw.test Pass:password123</p>
      </form>
    </main>)
}

export default function App() {
  const [me, setMe] = useState(undefined)
  const [tab, setTab] = useState(null)
  const [toast, setToast] = useState(null)
  useEffect(() => { api.get('login.php').then(setMe).catch(() => setMe(null)) }, [])
  useEffect(() => { if (!toast) return; const t = setTimeout(() => setToast(null), 5000); return () => clearTimeout(t) }, [toast])
  const notify = (t, kind) => setToast({ t, kind })

  if (me === undefined) return <main className="gate"><p className="muted">Connecting…</p></main>
  if (!me) return <Login onLogin={(u) => { setMe(u); setTab(null) }} />
  const tabs = NAV[me.role]
  const cur = tab && tabs.some((t) => t[0] === tab) ? tab : tabs[0][0]
  return (
    <div className="shell">
      <aside>
        <div className="brand"><img className="logo sm" src="/theater-logo.png" alt="" /><b>EntabladoTanaw</b></div>
        <nav>{tabs.map(([k, l]) => <button key={k} className={cur === k ? 'on' : ''} onClick={() => setTab(k)}>{l}</button>)}</nav>
        <div className="me"><b>{me.name}</b><small>{me.role}</small>
          <button className="btn ghost sm" onClick={async () => { await api.del('login.php').catch(() => {}); setMe(null) }}>Log out</button></div>
      </aside>
      <main>
        {isStaging && <div className="staging">STAGING: this is your dev branch, not the released version</div>}
        {toast && <div className={`toast ${toast.kind}`} role="status">{toast.t}</div>}
        {cur === 'attendance' ? <Attendance key={cur} me={me} notify={notify} /> : <Resource key={cur} k={cur} me={me} notify={notify} />}
      </main>
    </div>)
}