<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$authenticated = false;
if (!empty($_SESSION['owner_id']) && !empty($_SESSION['session_hash'])) {
    $query = db()->prepare(
        'SELECT owner_id, expires_at, revoked_at FROM owner_sessions WHERE session_hash = ?'
    );
    $query->execute([$_SESSION['session_hash']]);
    $sessionRecord = $query->fetch();
    $authenticated = $sessionRecord
        && (int)$sessionRecord['owner_id'] === 1
        && $sessionRecord['revoked_at'] === null
        && strtotime($sessionRecord['expires_at'] . ' UTC') > time();
}

$resetToken = isset($_GET['reset-password']) && is_string($_GET['reset-password']) && preg_match('/^[a-f0-9]{64}$/', $_GET['reset-password'])
    ? $_GET['reset-password'] : '';
$verifyToken = isset($_GET['verify-email']) && is_string($_GET['verify-email']) && preg_match('/^[a-f0-9]{64}$/', $_GET['verify-email'])
    ? $_GET['verify-email'] : '';
$flowToken = $resetToken ?: $verifyToken;
$flowType = $resetToken ? 'reset-password' : ($verifyToken ? 'verify-email' : '');
$ownerEmail = '';
if ($authenticated) {
    $ownerEmail = (string)(db()->query('SELECT email FROM owners WHERE id = 1')->fetchColumn() ?: '');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?= $authenticated ? 'Owner Dashboard' : 'Owner Sign In' ?> | Mubtasim Fuad</title>
  <style>
    :root{--navy:#101d35;--navy-light:#1a2c4e;--gold:#c8a45d;--ink:#1e293b;--muted:#627087;--line:#e2e8f0;--paper:#f4f6f9;--white:#fff;--danger:#a33636;--ok:#236447}
    *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:15px/1.55 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}button,input,textarea,select{font:inherit}button{cursor:pointer}
    .login-wrap{min-height:100vh;display:grid;place-items:center;padding:1.2rem}.login{width:min(100%,440px);padding:2rem;border:1px solid var(--line);border-radius:18px;background:var(--white);box-shadow:0 20px 50px #101d351a}.brand{color:var(--gold);font-size:.77rem;font-weight:800;letter-spacing:.15em}.login h1{margin:.5rem 0;font:700 2rem Georgia,serif;color:var(--navy)}.login p,.help{color:var(--muted)}
    label{display:block;margin:.85rem 0 .35rem;font-size:.86rem;font-weight:700}input,textarea,select{width:100%;padding:.75rem .85rem;border:1px solid #cbd3df;border-radius:8px;background:#fff;color:var(--ink)}textarea{min-height:230px;resize:vertical;font:13px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace}.btn{border:1px solid var(--navy);border-radius:8px;padding:.7rem 1rem;background:var(--navy);color:#fff;font-weight:700}.btn:hover:not(:disabled){background:var(--navy-light)}.btn:disabled{opacity:.55;cursor:wait}.btn.gold{border-color:var(--gold);background:var(--gold);color:var(--navy)}.btn.secondary{border-color:var(--line);background:#fff;color:var(--navy)}.btn.danger{border-color:var(--danger);background:#fff;color:var(--danger)}.actions{display:flex;flex-wrap:wrap;gap:.6rem;margin-top:1rem}
    .message{min-height:1.5em;margin:.8rem 0;color:var(--muted)}.message[data-kind=error]{color:var(--danger)}.message[data-kind=success]{color:var(--ok)}[hidden]{display:none!important}
    .app{min-height:100vh;display:grid;grid-template-columns:260px minmax(0,1fr)}aside{position:sticky;top:0;height:100vh;overflow-y:auto;padding:1.4rem 1rem;background:var(--navy);color:#fff}.aside-brand{padding:.35rem .7rem 1.4rem;border-bottom:1px solid #ffffff24}.aside-brand strong{display:block;font:700 1.12rem Georgia,serif}.aside-brand span{color:var(--gold);font-size:.7rem;letter-spacing:.13em}.owner-card{margin:1rem .2rem;padding:.9rem;border:1px solid #ffffff20;border-radius:10px;background:#ffffff0b;font-size:.84rem}.owner-card b{display:block;color:var(--gold);font-size:.9rem}.owner-card small{display:block;color:#cad2df;margin-top:.25rem}
    nav{display:grid;gap:.25rem;margin-top:1rem}nav button{padding:.65rem .75rem;border:0;border-radius:8px;background:transparent;color:#dce4ef;text-align:left;font-weight:600}nav button:hover,nav button[aria-current=page]{background:#ffffff14;color:#fff}nav button[aria-current=page]{box-shadow:inset 3px 0 var(--gold)}.side-foot{margin:1.2rem .2rem 0;color:#aab8ca;font-size:.75rem}
    main{min-width:0;padding:clamp(1rem,3vw,2.4rem)}.topbar{display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:1.4rem}.topbar h1{margin:0;color:var(--navy);font:700 clamp(1.5rem,3vw,2rem) Georgia,serif}.eyebrow{margin:0 0 .2rem;color:#92763d;font-size:.7rem;font-weight:800;letter-spacing:.16em;text-transform:uppercase}.panel{padding:clamp(1rem,2.5vw,1.6rem);border:1px solid var(--line);border-radius:14px;background:#fff;box-shadow:0 8px 26px #101d3509}.panel h2{margin:0 0 .35rem;color:var(--navy);font:700 1.2rem Georgia,serif}.panel h3{margin:1.4rem 0 .5rem;color:var(--navy);font-size:1rem}.panel+.panel{margin-top:1rem}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:1rem}.stat{padding:1.2rem;border:1px solid var(--line);border-radius:12px;background:#fff}.stat strong{display:block;color:var(--navy);font:700 1.8rem Georgia,serif}.stat span{color:var(--muted);font-size:.84rem}.editor{max-width:980px}.editor textarea{min-height:340px}.record-list{display:grid;gap:.7rem;margin-top:1rem}.record{padding:.85rem;border:1px solid var(--line);border-radius:9px;overflow-wrap:anywhere}.record audio{display:block;width:100%;margin:.5rem 0}.record small{color:var(--muted)}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;font-size:.82rem}th,td{padding:.65rem;text-align:left;border-bottom:1px solid var(--line);vertical-align:top}th{color:var(--navy)}.tag{display:inline-block;padding:.2rem .45rem;border-radius:99px;background:#f2eee5;color:#6b582c;font-size:.72rem;font-weight:700}.summary-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:1rem}.summary{padding:1.2rem;border-radius:12px;background:var(--navy);color:#fff}.summary b{display:block;margin:.3rem 0;color:var(--gold);font:700 1.2rem Georgia,serif}.summary small{color:#d7dfeb}
    @media(max-width:800px){.app{grid-template-columns:1fr}aside{position:relative;height:auto;padding:.9rem}.aside-brand{padding:.2rem .3rem .8rem}.owner-card{display:none}nav{display:flex;overflow-x:auto;padding:.2rem 0 .5rem}nav button{flex:0 0 auto;white-space:nowrap}.side-foot{display:none}main{padding:1rem}.topbar{align-items:flex-start}}@media(max-width:480px){.topbar{flex-direction:column}.topbar>.btn{width:100%}.login{padding:1.3rem}}
  </style>
</head>
<body>
<?php if (!$authenticated): ?>
  <main class="login-wrap">
    <section class="login" aria-labelledby="login-title">
      <p class="brand">MUBTASIM FUAD · PRIVATE ADMINISTRATION</p>
      <?php if ($flowToken !== ''): ?>
        <h1 id="login-title"><?= $flowType === 'reset-password' ? 'Reset owner password' : 'Verify recovery email' ?></h1>
        <p><?= $flowType === 'reset-password' ? 'Choose a new password for the verified owner account.' : 'Confirm this address to enable secure password recovery.' ?></p>
        <form id="recovery-flow-form">
          <?php if ($flowType === 'reset-password'): ?>
            <label for="recovery-password">New password</label><input id="recovery-password" name="password" type="password" minlength="12" maxlength="1024" autocomplete="new-password" required>
          <?php endif; ?>
          <div class="actions"><button class="btn" type="submit"><?= $flowType === 'reset-password' ? 'Reset password' : 'Verify recovery email' ?></button></div>
        </form>
        <p id="recovery-flow-message" class="message" role="status"></p>
      <?php else: ?>
        <h1 id="login-title">Owner sign in</h1>
        <p>Administration access is reserved for MUBTASIM FUAD.</p>
        <form id="login-form">
          <label for="username">Owner username</label><input id="username" name="username" autocomplete="username" value="mubtasim" required maxlength="80">
          <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required maxlength="1024">
          <div class="actions"><button class="btn" type="submit">Sign in securely</button></div>
        </form>
        <p id="login-message" class="message" role="status"></p>
        <details><summary>Forgot your password?</summary>
          <form id="recovery-request-form"><label for="recovery-email">Verified recovery email</label><input id="recovery-email" name="email" type="email" required autocomplete="email"><div class="actions"><button class="btn secondary" type="submit">Send recovery link</button></div></form>
          <p id="recovery-request-message" class="message" role="status"></p>
        </details>
      <?php endif; ?>
    </section>
  </main>
<?php else: ?>
  <div class="app">
    <aside>
      <div class="aside-brand"><span>PORTFOLIO CONTROL</span><strong>Owner dashboard</strong></div>
      <div class="owner-card"><b>Owner: MUBTASIM FUAD</b><small>Role: Website Owner &amp; Administrator</small><small>Access: Full Administrative Control</small></div>
      <nav id="admin-navigation" aria-label="Administration sections">
        <button type="button" data-panel="overview" aria-current="page">Overview</button>
        <button type="button" data-panel="settings">Settings</button>
        <button type="button" data-panel="profile">Profile</button>
        <button type="button" data-panel="cv">CV &amp; photograph</button>
        <button type="button" data-panel="experience">Experience</button>
        <button type="button" data-panel="education">Education</button>
        <button type="button" data-panel="skills">Skills &amp; languages</button>
        <button type="button" data-panel="certifications">Certifications &amp; references</button>
        <button type="button" data-panel="voice">Voice introduction</button>
        <button type="button" data-panel="appearance">Appearance</button>
        <button type="button" data-panel="sections">Sections &amp; navigation</button>
        <button type="button" data-panel="seo">SEO</button>
        <button type="button" data-panel="website">Website settings</button>
        <button type="button" data-panel="security">Security</button>
        <button type="button" data-panel="backups">Backup &amp; restore</button>
      </nav>
      <p class="side-foot">Owner-only area · Changes are logged</p>
    </aside>
    <main>
      <header class="topbar"><div><p class="eyebrow">MUBTASIM FUAD · OWNER</p><h1 id="panel-title">Administration overview</h1></div><button id="logout-button" class="btn secondary" type="button">Sign out</button></header>
      <div id="dashboard-message" class="message" role="status" aria-live="polite"></div>
      <section data-content="overview">
        <div class="summary-cards">
          <article class="summary"><small>Owner</small><b>MUBTASIM FUAD</b><small>Website Owner &amp; Administrator</small></article>
          <article class="summary"><small>Access</small><b>Full control</b><small>Portfolio, appearance, SEO and security</small></article>
          <article class="summary"><small>Website</small><b>Live portfolio</b><small>Public access is read-only</small></article>
        </div>
        <div class="grid" style="margin-top:1rem">
          <article class="stat"><strong id="overview-sections">—</strong><span>Settings sections</span></article>
          <article class="stat"><strong id="overview-sessions">—</strong><span>Active owner sessions</span></article>
          <article class="stat"><strong id="overview-backup">Ready</strong><span>Content backup</span></article>
        </div>
        <article class="panel" style="margin-top:1rem"><h2>Manage your portfolio</h2><p class="help">Choose a settings area from the sidebar. Public visitors can read published content only; every administrative API request verifies the owner session.</p></article>
      </section>
      <section data-content="settings" hidden>
        <div class="grid">
          <article class="panel"><h2>Profile &amp; contact</h2><p class="help">Name, professional title, biography, contact information and social links.</p><button class="btn secondary" type="button" data-open-panel="profile">Open profile settings</button></article>
          <article class="panel"><h2>Portfolio content</h2><p class="help">CV, experience, education, skills, languages, certifications and references.</p><button class="btn secondary" type="button" data-open-panel="cv">Open content settings</button></article>
          <article class="panel"><h2>Appearance &amp; navigation</h2><p class="help">Colors, typography, layout, sections, navigation and footer.</p><button class="btn secondary" type="button" data-open-panel="appearance">Open appearance settings</button></article>
          <article class="panel"><h2>SEO &amp; website</h2><p class="help">Search metadata, sharing, sitemap, public features and maintenance mode.</p><button class="btn secondary" type="button" data-open-panel="seo">Open SEO settings</button></article>
          <article class="panel"><h2>Security &amp; recovery</h2><p class="help">Password, verified recovery email, active sessions, login attempts and audit activity.</p><button class="btn secondary" type="button" data-open-panel="security">Open security settings</button></article>
          <article class="panel"><h2>Backups</h2><p class="help">Export portfolio data and media or restore a confirmed backup.</p><button class="btn secondary" type="button" data-open-panel="backups">Open backup settings</button></article>
        </div>
      </section>
      <section data-content="profile" hidden><div class="panel editor"><h2>Profile and contact information</h2><p class="help">Edit your display name, title, biography, contact details, location and social URLs.</p><div data-editor="profile"></div></div></section>
      <section data-content="cv" hidden>
        <article class="panel"><h2>CV &amp; profile photograph</h2><p class="help">Upload a PDF CV or a JPEG, PNG or WebP profile photograph. Files are stored outside the public web root. CV publication is controlled in its settings below.</p>
          <form id="media-upload-form"><label for="media-kind">File type</label><select id="media-kind"><option value="cv">CV (PDF)</option><option value="photo">Profile photograph</option></select><label for="media-file">Choose file</label><input id="media-file" type="file" required><div class="actions"><button class="btn" type="submit">Upload and publish</button></div></form><p id="media-message" class="message" role="status"></p>
          <div class="actions"><button class="btn danger" id="remove-cv" type="button">Remove current CV</button><button class="btn danger" id="remove-photo" type="button">Remove current photograph</button></div>
          <div data-editor="cv"></div>
        </article>
      </section>
      <section data-content="experience" hidden><div class="panel editor"><h2>Work experience</h2><p class="help">Edit the ordered JSON list. Each item may include role, company, location, dates, description and responsibilities. Add, remove or reorder entries in the array.</p><div data-editor="experience"></div></div></section>
      <section data-content="education" hidden><div class="panel editor"><h2>Academic qualifications</h2><p class="help">Manage the ordered qualification list. Each item may include degree, institution, status, result and dates.</p><div data-editor="education"></div></div></section>
      <section data-content="skills" hidden><div class="panel editor"><h2>Skills and languages</h2><p class="help">Edit skills and language proficiency lists as JSON arrays.</p><div data-editor="skills"></div><div data-editor="languages"></div></div></section>
      <section data-content="certifications" hidden><div class="panel editor"><h2>Certifications and references</h2><p class="help">Manage professional certifications and reference information. These settings are kept separate from authentication data.</p><div data-editor="certifications"></div><div data-editor="references"></div></div></section>
      <section data-content="voice" hidden><div class="panel"><h2>Voice introduction</h2><p class="help">Preview an upload before publishing. Draft recordings are private until published.</p>
        <form id="voice-upload-form"><label for="voice-file">Voice audio (MP3, WAV, OGG or M4A, up to 20 MB)</label><input id="voice-file" type="file" accept=".mp3,.wav,.ogg,.m4a,audio/*" required><audio id="voice-preview" controls hidden></audio><div class="actions"><button class="btn" type="submit">Save as draft</button></div></form><p id="voice-message" class="message" role="status"></p>
        <div id="voice-list" class="record-list"></div>
      </div></section>
      <section data-content="appearance" hidden><div class="panel editor"><h2>Website appearance</h2><p class="help">Configure colors, theme, typography, section spacing, layout and animation preferences.</p><div data-editor="appearance"></div></div></section>
      <section data-content="sections" hidden><div class="panel editor"><h2>Page sections, navigation and footer</h2><p class="help">Manage the ordered navigation/section list, visibility, labels and footer copy.</p><div data-editor="sections"></div></div></section>
      <section data-content="seo" hidden><div class="panel editor"><h2>SEO and sharing metadata</h2><p class="help">Configure title, description, canonical URL, social preview, robots directives and structured data.</p><div data-editor="seo"></div></div></section>
      <section data-content="website" hidden><div class="panel editor"><h2>Website and public feature settings</h2><p class="help">Set website name/domain, maintenance mode and available public features.</p><div data-editor="website"></div></div></section>
      <section data-content="security" hidden>
        <article class="panel"><h2>Change owner password</h2><form id="password-form"><label for="current-password">Current password</label><input id="current-password" type="password" autocomplete="current-password" required><label for="new-password">New password (at least 12 characters)</label><input id="new-password" type="password" autocomplete="new-password" minlength="12" required><div class="actions"><button class="btn" type="submit">Update password</button></div></form><p id="password-message" class="message" role="status"></p></article>
        <article class="panel"><h2>Verified recovery email</h2><p class="help">A verification email is required before password recovery is enabled. Configure server mail delivery.</p><p id="recovery-status" class="tag"></p><form id="recovery-email-form"><label for="security-email">Recovery email</label><input id="security-email" type="email" value="<?= htmlspecialchars($ownerEmail, ENT_QUOTES, 'UTF-8') ?>" required><div class="actions"><button class="btn secondary" type="submit">Send verification link</button></div></form><p id="recovery-email-message" class="message" role="status"></p></article>
        <article class="panel editor"><h2>Session expiry</h2><p class="help">Configure the lifetime for new sessions in minutes (15–1440).</p><div data-editor="security"></div></article>
        <article class="panel"><h2>Active sessions</h2><div class="table-wrap"><table><thead><tr><th>Session</th><th>IP address</th><th>Device</th><th>Last active</th><th>Expires</th><th></th></tr></thead><tbody id="session-table"></tbody></table></div></article>
        <article class="panel"><h2>Recent login attempts</h2><div class="table-wrap"><table><thead><tr><th>Time</th><th>IP address</th><th>Result</th></tr></thead><tbody id="attempt-table"></tbody></table></div></article>
        <article class="panel"><h2>Administrative activity</h2><div class="table-wrap"><table><thead><tr><th>Time</th><th>Action</th><th>Details</th><th>IP address</th></tr></thead><tbody id="activity-table"></tbody></table></div></article>
      </section>
      <section data-content="backups" hidden><div class="panel"><h2>Backup and restore</h2><p class="help">Backups contain editable website settings and uploaded media; owner credentials, recovery data and session secrets are excluded. Keep backup files private.</p><div class="actions"><button class="btn" id="backup-download" type="button">Download backup</button></div><p id="backup-message" class="message" role="status"></p>
        <h3>Restore a backup</h3><p class="help">Restore replaces matching website settings/media. Type <strong>RESTORE MUBTASIM FUAD</strong> to confirm. Create and keep a separate backup before restoring.</p><form id="restore-form"><label for="backup-file">Backup (.json.gz)</label><input id="backup-file" type="file" accept=".gz,application/gzip" required><label for="restore-confirmation">Confirmation phrase</label><input id="restore-confirmation" required autocomplete="off"><div class="actions"><button class="btn danger" type="submit">Restore backup</button></div></form><p id="restore-message" class="message" role="status"></p></div></section>
    </main>
  </div>
<?php endif; ?>
<script>
(() => {
  "use strict";
  const api = (path, options = {}) => fetch(path, { credentials: "same-origin", ...options, headers: { ...(options.headers || {}) } });
  const message = (element, text, kind = "") => { element.textContent = text; element.dataset.kind = kind; };
  const flowToken = <?= json_encode($flowToken) ?>;
  const flowType = <?= json_encode($flowType) ?>;
  <?php if (!$authenticated): ?>
  const flowForm = document.getElementById("recovery-flow-form");
  if (flowForm) {
    flowForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      const target = document.getElementById("recovery-flow-message");
      try {
        const path = flowType === "reset-password" ? "/api/recovery/reset" : "/api/recovery/verify-email";
        const payload = { token: flowToken };
        if (flowType === "reset-password") payload.password = flowForm.elements.password.value;
        const response = await api(path, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload) });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "The request could not be completed.");
        message(target, result.message, "success");
        flowForm.reset();
      } catch (error) { message(target, error.message, "error"); }
    });
  }
  const login = document.getElementById("login-form");
  if (login) login.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = login.querySelector("button");
    const target = document.getElementById("login-message");
    button.disabled = true;
    try {
      const response = await api("/api/admin/login", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ username: login.elements.username.value, password: login.elements.password.value }) });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || "Sign-in failed.");
      window.location.replace("/owner");
    } catch (error) { message(target, error.message, "error"); }
    finally { button.disabled = false; }
  });
  const recovery = document.getElementById("recovery-request-form");
  if (recovery) recovery.addEventListener("submit", async (event) => {
    event.preventDefault();
    const target = document.getElementById("recovery-request-message");
    try {
      const response = await api("/api/recovery/request", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ email: recovery.elements.email.value }) });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || "The request could not be completed.");
      message(target, result.message, "success");
      recovery.reset();
    } catch (error) { message(target, error.message, "error"); }
  });
  return;
  <?php else: ?>
  let csrf = "";
  let settings = {};
  const titles = { overview: "Administration overview", settings: "Website settings", profile: "Profile settings", cv: "CV & photograph", experience: "Work experience", education: "Education", skills: "Skills & languages", certifications: "Certifications & references", voice: "Voice introduction", appearance: "Website appearance", sections: "Sections & navigation", seo: "SEO settings", website: "Website settings", security: "Security settings", backups: "Backup & restore" };
  const request = async (path, options = {}) => {
    const headers = { ...(options.headers || {}) };
    if (csrf && options.method && options.method !== "GET") headers["X-CSRF-Token"] = csrf;
    const response = await api(path, { ...options, headers });
    if (path.endsWith("/backup") && response.ok) return response;
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || "The request could not be completed.");
    return result;
  };
  const showError = (error) => message(document.getElementById("dashboard-message"), error.message, "error");
  const nav = document.getElementById("admin-navigation");
  const switchPanel = (name) => {
    document.querySelectorAll("[data-content]").forEach((section) => { section.hidden = section.dataset.content !== name; });
    nav.querySelectorAll("button").forEach((button) => button.setAttribute("aria-current", button.dataset.panel === name ? "page" : "false"));
    document.getElementById("panel-title").textContent = titles[name] || "Owner settings";
  };
  nav.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-panel]");
    if (button) switchPanel(button.dataset.panel);
  });
  document.querySelector("main").addEventListener("click", (event) => {
    const shortcut = event.target.closest("button[data-open-panel]");
    if (shortcut) {
      switchPanel(shortcut.dataset.openPanel);
      nav.querySelector(`[data-panel="${shortcut.dataset.openPanel}"]`)?.focus();
    }
  });
  const makeListEditor = (items, listKey) => {
    const wrapper = document.createElement("div");
    const rows = document.createElement("div");
    rows.className = "record-list";
    const readRows = () => Array.from(rows.querySelectorAll("textarea")).map((area) => JSON.parse(area.value));
    const draw = (values) => {
      rows.replaceChildren();
      values.forEach((value, index) => {
        const row = document.createElement("article");
        row.className = "record";
        const label = document.createElement("label");
        label.textContent = `Item ${index + 1} (JSON)`;
        const area = document.createElement("textarea");
        area.spellcheck = false;
        area.value = JSON.stringify(value, null, 2);
        const controls = document.createElement("div");
        controls.className = "actions";
        const move = (offset, text) => {
          const button = document.createElement("button");
          button.type = "button";
          button.className = "btn secondary";
          button.textContent = text;
          button.disabled = index + offset < 0 || index + offset >= rows.children.length;
          button.addEventListener("click", () => {
            try { const current = readRows(); const [entry] = current.splice(index, 1); current.splice(index + offset, 0, entry); draw(current); }
            catch { showError(new Error("Fix invalid item JSON before reordering.")); }
          });
          return button;
        };
        controls.append(move(-1, "Move up"), move(1, "Move down"));
        const remove = document.createElement("button");
        remove.type = "button"; remove.className = "btn danger"; remove.textContent = "Delete";
        remove.addEventListener("click", () => {
          if (!confirm("Permanently delete this portfolio item?")) return;
          try { const current = readRows(); current.splice(index, 1); draw(current); }
          catch { showError(new Error("Fix invalid item JSON before deleting.")); }
        });
        controls.append(remove);
        row.append(label, area, controls);
        rows.append(row);
      });
    };
    const add = document.createElement("button");
    add.type = "button"; add.className = "btn secondary"; add.textContent = "Add item";
    add.addEventListener("click", () => {
      try {
        const current = readRows();
        if (listKey === "sections.items") current.push({ id: `new-section-${current.length + 1}`, title: "New section", label: "New section", enabled: true, order: current.length + 1, content: "" });
        else if (listKey === "experience") current.push({ role: "", company: "", location: "", dates: "", current: false, description: "", responsibilities: [] });
        else if (listKey === "education") current.push({ degree: "", institution: "", status: "", level: "", result: "", dates: "" });
        else if (listKey === "references") current.push({ name: "", role: "", organization: "", email: "", phone: "" });
        else if (listKey === "skills" || listKey === "languages") current.push({ name: "", level: "" });
        else current.push({ name: "", description: "" });
        draw(current);
      } catch { showError(new Error("Fix invalid item JSON before adding another item.")); }
    });
    draw(items);
    wrapper.append(rows, add);
    return { element: wrapper, read: readRows };
  };
  const renderEditors = () => {
    document.querySelectorAll("[data-editor]").forEach((container) => {
      const key = container.dataset.editor;
      const title = container.closest(".panel").querySelector("h2").textContent;
      const current = JSON.parse(JSON.stringify(settings[key] ?? []));
      const fields = document.createElement("div");
      fields.className = "record-list";
      const controls = {};
      if (Array.isArray(current)) {
        controls.list = makeListEditor(current, key);
        fields.append(controls.list.element);
      } else {
        Object.entries(current).forEach(([name, value]) => {
          const row = document.createElement("div");
          const label = document.createElement("label");
          label.textContent = name;
          if (Array.isArray(value) && !(key === "seo" && name === "structuredData")) {
            controls[name] = makeListEditor(value, key + "." + name);
            row.append(label, controls[name].element);
          } else if (Array.isArray(value)) {
            const area = document.createElement("textarea");
            area.spellcheck = false;
            area.value = JSON.stringify(value, null, 2);
            controls[name] = { element: area, read: () => JSON.parse(area.value) };
            row.append(label, area);
          } else if (value !== null && typeof value === "object") {
            const area = document.createElement("textarea");
            area.spellcheck = false;
            area.value = JSON.stringify(value, null, 2);
            controls[name] = { element: area, read: () => JSON.parse(area.value) };
            row.append(label, area);
          } else if (typeof value === "boolean") {
            const input = document.createElement("input");
            input.type = "checkbox"; input.checked = value;
            if (key === "security" && name === "recoveryEmailVerified") input.disabled = true;
            controls[name] = { element: input, read: () => input.checked };
            row.append(label, input);
          } else {
            const input = document.createElement("input");
            input.type = name.toLowerCase().includes("email") ? "email" : (typeof value === "number" ? "number" : "text");
            input.value = value === null ? "" : String(value);
            if (typeof value === "number") { input.min = "15"; input.max = "1440"; }
            if (key === "security" && name === "recoveryEmail") input.disabled = true;
            controls[name] = { element: input, read: () => typeof value === "number" ? Number(input.value) : input.value };
            row.append(label, input);
          }
          fields.append(row);
        });
        if (key === "sections" && !controls.items) {
          const label = document.createElement("label"); label.textContent = "Page sections";
          controls.items = makeListEditor([], "sections.items");
          fields.append(label, controls.items.element);
        }
      }
      const actions = document.createElement("div");
      actions.className = "actions";
      const save = document.createElement("button");
      save.type = "button";
      save.className = "btn";
      save.textContent = "Save changes";
      const cancel = document.createElement("button");
      cancel.type = "button";
      cancel.className = "btn secondary";
      cancel.textContent = "Cancel";
      const output = document.createElement("p");
      output.className = "message";
      output.setAttribute("role", "status");
      cancel.addEventListener("click", () => { renderEditors(); });
      save.addEventListener("click", async () => {
        save.disabled = true;
        try {
          const value = Array.isArray(current)
            ? controls.list.read()
            : Object.fromEntries(Object.entries(controls).map(([name, control]) => [name, control.read()]));
          const result = await request("/api/admin/settings", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ key, value }) });
          settings[key] = result.settings[key];
          renderEditors();
          const currentOutput = container.querySelector(".message");
          if (currentOutput) message(currentOutput, "Saved. The public website uses these settings.", "success");
          message(document.getElementById("dashboard-message"), "Changes saved.", "success");
          if (key === "sections") document.getElementById("overview-sections").textContent = String(settings.sections?.items?.length || 0);
        } catch (error) { message(output, error instanceof SyntaxError ? "Enter valid JSON before saving." : error.message, "error"); }
        finally { save.disabled = false; }
      });
      actions.append(save, cancel);
      container.replaceChildren(fields, actions, output);
    });
  };
  const loadSecurityTables = async () => {
    try {
      const [sessions, attempts, activity, backups] = await Promise.all([
        request("/api/admin/sessions"), request("/api/admin/attempts"), request("/api/admin/activity"), request("/api/admin/backup-status")
      ]);
      const sessionsBody = document.getElementById("session-table");
      sessionsBody.replaceChildren();
      sessions.sessions.forEach((session) => {
        const row = document.createElement("tr");
        const values = [session.current ? "Current session" : "Owner session", session.ip_address, session.user_agent, session.last_seen_at, session.expires_at];
        values.forEach((value) => { const cell = document.createElement("td"); cell.textContent = value; row.append(cell); });
        const action = document.createElement("td");
        if (!session.current && !session.revoked_at) {
          const button = document.createElement("button");
          button.className = "btn danger";
          button.type = "button";
          button.textContent = "Revoke";
          button.addEventListener("click", async () => {
            if (!confirm("Revoke this owner session?")) return;
            try { await request("/api/admin/revoke-session", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ sessionHash: session.sessionHash }) }); await loadSecurityTables(); }
            catch (error) { showError(error); }
          });
          action.append(button);
        } else action.textContent = session.revoked_at ? "Revoked" : "Active";
        row.append(action); sessionsBody.append(row);
      });
      document.getElementById("overview-sessions").textContent = String(sessions.sessions.filter((item) => !item.revoked_at && Date.parse(item.expires_at.replace(" ", "T") + "Z") > Date.now()).length);
      const appendRows = (target, rows, columns) => {
        const body = document.getElementById(target); body.replaceChildren();
        rows.forEach((item) => { const row = document.createElement("tr"); columns.forEach((key) => { const cell = document.createElement("td"); const value = item[key]; cell.textContent = value == null ? "" : (typeof value === "object" ? JSON.stringify(value) : String(value)); if (key === "was_successful") cell.textContent = value ? "Successful" : "Failed"; row.append(cell); }); body.append(row); });
      };
      appendRows("attempt-table", attempts.attempts, ["attempted_at", "ip_address", "was_successful"]);
      appendRows("activity-table", activity.activity, ["created_at", "action", "detail", "ip_address"]);
      const latestBackup = backups.history[0];
      document.getElementById("overview-backup").textContent = latestBackup ? `${latestBackup.operation} · ${latestBackup.created_at}` : "No backup yet";
    } catch (error) { showError(error); }
  };
  const loadAudio = async () => {
    const list = document.getElementById("voice-list");
    list.replaceChildren();
    try {
      const result = await request("/api/admin/audio");
      result.audio.forEach((record) => {
        const item = document.createElement("article"); item.className = "record";
        const title = document.createElement("strong"); title.textContent = record.originalName + " · " + record.status;
        const metadata = document.createElement("small"); metadata.textContent = record.mimeType + " · " + (record.size / 1048576).toFixed(2) + " MB";
        const player = document.createElement("audio"); player.controls = true; player.preload = "none"; player.src = record.audioUrl || record.previewUrl;
        const actions = document.createElement("div"); actions.className = "actions";
        if (record.status !== "published") {
          const publish = document.createElement("button"); publish.type = "button"; publish.className = "btn"; publish.textContent = "Publish";
          publish.addEventListener("click", async () => { try { await request(`/api/admin/audio/${encodeURIComponent(record.id)}/publish`, { method: "POST" }); await loadAudio(); } catch (error) { message(document.getElementById("voice-message"), error.message, "error"); } });
          actions.append(publish);
        } else {
          const unpublish = document.createElement("button"); unpublish.type = "button"; unpublish.className = "btn secondary"; unpublish.textContent = "Unpublish";
          unpublish.addEventListener("click", async () => { if (!confirm("Unpublish this voice introduction?")) return; try { await request(`/api/admin/audio/${encodeURIComponent(record.id)}/unpublish`, { method: "POST" }); await loadAudio(); } catch (error) { message(document.getElementById("voice-message"), error.message, "error"); } });
          actions.append(unpublish);
        }
        const remove = document.createElement("button"); remove.type = "button"; remove.className = "btn danger"; remove.textContent = "Delete";
        remove.addEventListener("click", async () => { if (!confirm(`Delete "${record.originalName}"?`)) return; try { await request(`/api/admin/audio/${encodeURIComponent(record.id)}`, { method: "DELETE" }); await loadAudio(); } catch (error) { message(document.getElementById("voice-message"), error.message, "error"); } });
        actions.append(remove); item.append(title, metadata, player, actions); list.append(item);
      });
    } catch (error) { message(document.getElementById("voice-message"), error.message, "error"); }
  };
  const init = async () => {
    try {
      csrf = (await request("/api/admin/csrf")).token;
      settings = (await request("/api/admin/settings")).settings;
      renderEditors();
      document.getElementById("overview-sections").textContent = String(settings.sections?.items?.length || 0);
      document.getElementById("recovery-status").textContent = settings.security?.recoveryEmailVerified ? "Verified: " + settings.security.recoveryEmail : "Not verified";
      await Promise.all([loadSecurityTables(), loadAudio()]);
    } catch (error) { showError(error); }
  };
  document.getElementById("logout-button").addEventListener("click", async () => {
    try { await request("/api/admin/logout", { method: "POST" }); window.location.replace("/owner"); }
    catch (error) { showError(error); }
  });
  document.getElementById("media-upload-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const output = document.getElementById("media-message");
    const data = new FormData(); data.append("kind", document.getElementById("media-kind").value); data.append("file", document.getElementById("media-file").files[0]);
    try { const result = await request("/api/admin/upload", { method: "POST", body: data }); message(output, result.message, "success"); document.getElementById("media-upload-form").reset(); settings = (await request("/api/admin/settings")).settings; renderEditors(); }
    catch (error) { message(output, error.message, "error"); }
  });
  const removeMedia = async (kind) => {
    const id = kind === "cv" ? settings.cv?.fileId : settings.profile?.photoId;
    const output = document.getElementById("media-message");
    if (!id) { message(output, `No current ${kind === "cv" ? "CV" : "profile photograph"} is uploaded.`, "error"); return; }
    if (!confirm(`Permanently remove the current ${kind === "cv" ? "CV" : "profile photograph"}?`)) return;
    try {
      const result = await request("/api/admin/media-remove", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ id }) });
      message(output, result.message, "success");
      settings = (await request("/api/admin/settings")).settings;
      renderEditors();
    } catch (error) { message(output, error.message, "error"); }
  };
  document.getElementById("remove-cv").addEventListener("click", () => removeMedia("cv"));
  document.getElementById("remove-photo").addEventListener("click", () => removeMedia("photo"));
  document.getElementById("voice-file").addEventListener("change", (event) => {
    const file = event.target.files[0]; const preview = document.getElementById("voice-preview");
    if (!file) { preview.hidden = true; return; }
    if (file.size < 1 || file.size > 20 * 1024 * 1024) { message(document.getElementById("voice-message"), "Audio must be between 1 byte and 20 MB.", "error"); event.target.value = ""; preview.hidden = true; return; }
    preview.src = URL.createObjectURL(file); preview.hidden = false;
  });
  document.getElementById("voice-upload-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const data = new FormData(); data.append("audio", document.getElementById("voice-file").files[0]);
    try { const result = await request("/api/admin/audio", { method: "POST", body: data }); message(document.getElementById("voice-message"), result.message, "success"); document.getElementById("voice-upload-form").reset(); document.getElementById("voice-preview").hidden = true; await loadAudio(); }
    catch (error) { message(document.getElementById("voice-message"), error.message, "error"); }
  });
  document.getElementById("password-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    try { const result = await request("/api/admin/security", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ currentPassword: document.getElementById("current-password").value, newPassword: document.getElementById("new-password").value }) }); message(document.getElementById("password-message"), result.message, "success"); event.target.reset(); csrf = (await request("/api/admin/csrf")).token; await loadSecurityTables(); }
    catch (error) { message(document.getElementById("password-message"), error.message, "error"); }
  });
  document.getElementById("recovery-email-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    try { const result = await request("/api/admin/recovery-email", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ email: document.getElementById("security-email").value }) }); message(document.getElementById("recovery-email-message"), result.message, "success"); }
    catch (error) { message(document.getElementById("recovery-email-message"), error.message, "error"); }
  });
  document.getElementById("backup-download").addEventListener("click", async () => {
    const output = document.getElementById("backup-message");
    try { const response = await request("/api/admin/backup"); const blob = await response.blob(); const link = document.createElement("a"); link.href = URL.createObjectURL(blob); link.download = "mubtasim-portfolio-backup.json.gz"; link.click(); URL.revokeObjectURL(link.href); message(output, "Backup downloaded.", "success"); }
    catch (error) { message(output, error.message, "error"); }
  });
  document.getElementById("restore-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!confirm("This will replace saved website settings and matching media. Continue?")) return;
    const data = new FormData(); data.append("backup", document.getElementById("backup-file").files[0]); data.append("confirmation", document.getElementById("restore-confirmation").value);
    try { const result = await request("/api/admin/restore", { method: "POST", body: data }); message(document.getElementById("restore-message"), result.message, "success"); await init(); }
    catch (error) { message(document.getElementById("restore-message"), error.message, "error"); }
  });
  init();
  <?php endif; ?>
})();
</script>
</body>
</html>
