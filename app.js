(() => {
  const C_IDS = ["c1", "c2", "c3", "c4", "c5", "c6"];
  const emptyState = { shots: [], cProfiles: [], pitches: [], clients: [] };
  const app = document.getElementById("app");

  let state = { ...emptyState };
  let target = { type: "c", id: "c1" };
  let workingC = null;
  let workingPitch = null;
  let loading = true;
  let status = "";
  let error = "";
  let draggingId = "";
  let searchIds = [];
  let bankFilter = "";
  let uploadState = { active: false, percent: 0, label: "" };

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
  const jsonHeaders = { "Content-Type": "application/json", "X-CSRF-Token": csrfToken };

  function escapeHtml(value) {
    return String(value ?? "")
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;")
      .replaceAll("'", "&#039;");
  }

  function formatDate(value) {
    if (!value) return "none";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return "none";
    return new Intl.DateTimeFormat("ru-RU", { day: "2-digit", month: "2-digit", year: "2-digit" }).format(date);
  }

  async function request(action, options = {}) {
    const response = await fetch(`./api.php?action=${encodeURIComponent(action)}`, options);
    if (response.status === 401) {
      window.location.assign("./login.php");
      throw new Error("Authentication required.");
    }
    if (!response.ok) {
      const message = await response.text();
      throw new Error(message || `Request failed with ${response.status}`);
    }
    return response.json();
  }

  async function postJson(action, payload) {
    return request(action, {
      method: "POST",
      headers: jsonHeaders,
      body: JSON.stringify(payload)
    });
  }

  function normalizeState(next) {
    const normalized = next && Array.isArray(next.cProfiles) ? next : { ...emptyState };
    normalized.shots = Array.isArray(normalized.shots) ? normalized.shots : [];
    normalized.cProfiles = Array.isArray(normalized.cProfiles) ? normalized.cProfiles : [];
    normalized.pitches = Array.isArray(normalized.pitches) ? normalized.pitches : [];
    normalized.clients = Array.isArray(normalized.clients) ? normalized.clients : [];
    return normalized;
  }

  function cloneC(profile) {
    return profile ? {
      ...profile,
      description: profile.description || profile.vibe || "",
      featuredClientIds: [...(profile.featuredClientIds || [])],
      shotIds: [...(profile.shotIds || [])]
    } : null;
  }

  function clonePitch(pitch) {
    return pitch ? {
      ...pitch,
      description: pitch.description || pitch.contextNote || "",
      featuredClientIds: [...(pitch.featuredClientIds || [])],
      shotIds: [...(pitch.shotIds || [])]
    } : null;
  }

  function hydrateWorking() {
    searchIds = [];

    if (target.type === "c") {
      workingC = cloneC(state.cProfiles.find((item) => item.id === target.id));
      workingPitch = null;
      return;
    }

    if (target.type === "pitch") {
      workingPitch = clonePitch(state.pitches.find((item) => item.id === target.id));
      workingC = null;
      return;
    }

    workingC = null;
    workingPitch = null;
  }

  async function refreshState() {
    state = normalizeState(await request("state"));

    if (target.type === "c" && !state.cProfiles.some((profile) => profile.id === target.id)) {
      target = { type: "c", id: "c1" };
    }
    if (target.type === "pitch" && !state.pitches.some((pitch) => pitch.id === target.id)) {
      target = { type: "c", id: "c1" };
    }

    hydrateWorking();
  }

  function title() {
    if (target.type === "c") return workingC?.label || target.id.toUpperCase();
    if (target.type === "pitch") return workingPitch ? `${workingPitch.parentC.toUpperCase()} / ${workingPitch.slug}` : "Pitch";
    return "Essential Shot Bank";
  }

  function shotMap() {
    return new Map(state.shots.map((shot) => [shot.id, shot]));
  }

  function clientMap() {
    return new Map(state.clients.map((client) => [client.id, client]));
  }

  function clientName(clientId) {
    return clientMap().get(clientId)?.name || "";
  }

  function selectedShotIds() {
    return new Set([
      ...((workingC && workingC.shotIds) || []),
      ...((workingPitch && workingPitch.shotIds) || [])
    ]);
  }

  function activeShotIds() {
    if (workingC) return workingC.shotIds || [];
    if (workingPitch) return workingPitch.shotIds || [];
    return [];
  }

  function mentionedClientsFor(shotIds) {
    const map = shotMap();
    const clients = clientMap();
    const seen = new Set();
    const result = [];

    for (const shotId of shotIds) {
      const shot = map.get(shotId);
      const clientId = shot?.clientId || "";
      const client = clients.get(clientId);
      if (client && !seen.has(client.id)) {
        seen.add(client.id);
        result.push(client);
      }
    }

    return result;
  }

  function affectedPages(shotId) {
    const pages = [];
    for (const profile of state.cProfiles) {
      if ((profile.shotIds || []).includes(shotId)) pages.push(profile.label);
    }
    for (const pitch of state.pitches) {
      if ((pitch.shotIds || []).includes(shotId)) pages.push(`${pitch.parentC.toUpperCase()}/${pitch.slug}`);
    }
    return pages;
  }

  function reorder(ids, fromId, toId) {
    const next = [...ids];
    const from = next.indexOf(fromId);
    const to = next.indexOf(toId);
    if (from < 0 || to < 0 || from === to) return next;
    const [item] = next.splice(from, 1);
    next.splice(to, 0, item);
    return next;
  }

  function moveShot(ids, shotId, direction) {
    const next = [...ids];
    const index = next.indexOf(shotId);
    const targetIndex = index + direction;
    if (index < 0 || targetIndex < 0 || targetIndex >= next.length) return next;
    const [item] = next.splice(index, 1);
    next.splice(targetIndex, 0, item);
    return next;
  }

  function setShotIds(nextIds) {
    if (workingC) workingC.shotIds = nextIds;
    if (workingPitch) workingPitch.shotIds = nextIds;
  }

  function render() {
    if (loading) {
      app.innerHTML = '<div class="boot">LIREAUTOUR ADMIN</div>';
      return;
    }

    app.innerHTML = `
      <main class="admin-shell">
        ${renderRail()}
        <section class="workspace">
          ${renderTopbar()}
          ${status ? `<div class="notice">${escapeHtml(status)}</div>` : ""}
          ${error ? `<div class="error">${escapeHtml(error)}</div>` : ""}
          ${renderWorkspace()}
        </section>
      </main>
    `;
  }

  function renderRail() {
    const cRows = C_IDS.map((id) => {
      const profile = state.cProfiles.find((item) => item.id === id);
      const active = target.type === "c" && target.id === id ? " active" : "";
      return `
        <button type="button" class="nav-row${active}" data-action="target" data-target-type="c" data-id="${id}">
          <span>${id.toUpperCase()}</span>
          <small>${profile?.published ? "live" : "disabled"}</small>
        </button>
      `;
    }).join("");

    const pitchRows = state.pitches.length
      ? state.pitches.map((pitch) => {
          const active = target.type === "pitch" && target.id === pitch.id ? " active" : "";
          const meta = pitch.needsReview ? "review" : pitch.published ? "live" : "disabled";
          return `
            <button type="button" class="nav-row${active}" data-action="target" data-target-type="pitch" data-id="${escapeHtml(pitch.id)}">
              <span>${escapeHtml(pitch.parentC.toUpperCase())} / ${escapeHtml(pitch.slug)}</span>
              <small>${meta}</small>
            </button>
          `;
        }).join("")
      : '<span class="muted-line">none</span>';

    return `
      <aside class="rail" aria-label="Admin navigation">
        <div class="rail-brand">
          <span>LIREAUTOUR</span>
          <button type="button" data-action="sync">Sync</button>
        </div>

        <nav class="rail-section">
          <p>C Profiles</p>
          ${cRows}
        </nav>

        <nav class="rail-section">
          <p>Pitches</p>
          ${pitchRows}
        </nav>

        <nav class="rail-section rail-bottom">
          <button type="button" class="nav-row${target.type === "bank" ? " active" : ""}" data-action="target" data-target-type="bank">
            <span>Shot Bank</span>
            <small>${state.shots.length}</small>
          </button>
          <a class="nav-row nav-link" href="./auth/credentials.php">
            <span>Passkeys</span>
            <small>secure</small>
          </a>
          <a class="nav-row nav-link" href="./logout.php">
            <span>Logout</span>
            <small>session</small>
          </a>
        </nav>
      </aside>
    `;
  }

  function renderTopbar() {
    const liveCount = state.cProfiles.filter((profile) => profile.published).length;
    const currentC = target.type === "pitch" && workingPitch
      ? workingPitch.parentC
      : target.type === "c"
        ? target.id
        : "c1";
    const cOptions = state.cProfiles.map((profile) => (
      `<option value="${escapeHtml(profile.id)}" ${profile.id === currentC ? "selected" : ""}>${escapeHtml(profile.label)}</option>`
    )).join("");

    return `
      <header class="topbar">
        <div>
          <p class="overline">admin.lireautour.ru</p>
          <h1>${escapeHtml(title())}</h1>
        </div>
        <div class="topbar-tools">
          <div class="quick-stats" aria-label="Portfolio status">
            <span>${state.shots.length} shots</span>
            <span>${state.clients.length} clients</span>
            <span>${state.pitches.length} pitches</span>
            <span>${liveCount}/6 live</span>
          </div>
          <form class="create-pitch" data-action="create-pitch">
            <select name="parentC" aria-label="Parent C">${cOptions}</select>
            <input name="slug" placeholder="slug" autocomplete="off" />
            <button type="submit">New pitch</button>
          </form>
        </div>
      </header>
    `;
  }

  function renderWorkspace() {
    if (target.type === "c" && workingC) return renderCEditor();
    if (target.type === "pitch" && workingPitch) return renderPitchEditor();
    if (target.type === "bank") return renderShotBank();
    return '<div class="empty">No editor selected.</div>';
  }

  function renderCEditor() {
    return renderEditorGrid(
      `
        <section class="editor-panel">
          ${renderPanelHeader(`${workingC.label} Profile`, workingC.published ? "published" : "disabled")}
          <label class="toggle-row">
            Published
            <input type="checkbox" data-field="c.published" ${workingC.published ? "checked" : ""} />
          </label>
          <label>
            Description
            <textarea data-field="c.description" rows="4">${escapeHtml(workingC.description)}</textarea>
          </label>
          ${renderFeaturedClients("c", workingC.featuredClientIds || [], workingC.shotIds || [])}
          <button type="button" class="primary" data-action="save-c">Save ${escapeHtml(workingC.label)}</button>
        </section>
      `,
      renderShotOrder("Stream order", workingC.shotIds || []),
      renderShotSearch(workingC.description || "")
    );
  }

  function renderPitchEditor() {
    const reviewTools = workingPitch.needsReview
      ? `
        <button type="button" data-action="review-pitch" data-review-action="keep">Keep</button>
        <button type="button" data-action="review-pitch" data-review-action="disable">Disable</button>
      `
      : "";

    return renderEditorGrid(
      `
        <section class="editor-panel">
          ${renderPanelHeader(`${workingPitch.parentC.toUpperCase()} Pitch`, workingPitch.published ? "published" : "disabled")}
          <label class="toggle-row">
            Published
            <input type="checkbox" data-field="pitch.published" ${workingPitch.published ? "checked" : ""} />
          </label>
          <label class="toggle-row">
            Root link
            <input type="checkbox" data-field="pitch.allowLireautourRootLink" ${workingPitch.allowLireautourRootLink ? "checked" : ""} />
          </label>
          <label class="toggle-row">
            C root link
            <input type="checkbox" data-field="pitch.allowCRootLink" ${workingPitch.allowCRootLink ? "checked" : ""} />
          </label>
          <label>
            Description
            <textarea data-field="pitch.description" rows="4">${escapeHtml(workingPitch.description)}</textarea>
          </label>
          ${renderFeaturedClients("pitch", workingPitch.featuredClientIds || [], workingPitch.shotIds || [])}
          <div class="button-line">
            <button type="button" class="primary" data-action="save-pitch">Save pitch</button>
            ${reviewTools}
            <button type="button" class="danger" data-action="delete-pitch">Delete</button>
          </div>
          <p class="fine">Next review: ${formatDate(workingPitch.nextReviewAt)}</p>
        </section>
      `,
      renderShotOrder("Pitch order", workingPitch.shotIds || []),
      renderShotSearch(workingPitch.description || "")
    );
  }

  function renderFeaturedClients(scope, selectedClientIds, shotIds) {
    const availableClients = mentionedClientsFor(shotIds);
    const selected = new Set(selectedClientIds);
    const checkedCount = selectedClientIds.length;

    if (availableClients.length === 0) {
      return '<div class="empty compact">Link clients to photos in this page to build the public client line.</div>';
    }

    const boxes = availableClients.map((client) => {
      const checked = selected.has(client.id);
      const disabled = !checked && checkedCount >= 5;
      return `
        <label class="check-row">
          <input
            type="checkbox"
            data-field="${scope}.featuredClientIds"
            data-client-id="${escapeHtml(client.id)}"
            ${checked ? "checked" : ""}
            ${disabled ? "disabled" : ""}
          />
          <span>${escapeHtml(client.name)}</span>
        </label>
      `;
    }).join("");

    return `
      <section class="client-checks">
        <div class="mini-header">
          <strong>Featured clients</strong>
          <span>${Math.min(checkedCount, 5)}/5</span>
        </div>
        ${boxes}
      </section>
    `;
  }

  function renderEditorGrid(left, center, right) {
    return `
      <div class="editor-grid">
        ${left}
        ${center}
        ${right}
      </div>
    `;
  }

  function renderPanelHeader(titleText, meta) {
    return `
      <div class="panel-header">
        <h2>${escapeHtml(titleText)}</h2>
        <span>${escapeHtml(meta)}</span>
      </div>
    `;
  }

  function renderShotOrder(titleText, shotIds) {
    const map = shotMap();
    const ordered = shotIds.map((id) => map.get(id)).filter(Boolean);
    const rows = ordered.map((shot, index) => `
      <li draggable="true" data-drag-shot="${escapeHtml(shot.id)}" data-drop-shot="${escapeHtml(shot.id)}">
        <img src="${escapeHtml(shot.thumbUrl)}" alt="" />
        <div>
          <strong>${escapeHtml(shot.filename)}</strong>
          <small>${escapeHtml(clientName(shot.clientId) || "no client")}</small>
          ${renderClientSelect(shot, "small-select")}
        </div>
        <div class="order-actions">
          <button type="button" title="Move up" data-action="move-shot" data-id="${escapeHtml(shot.id)}" data-direction="-1" ${index === 0 ? "disabled" : ""}>Up</button>
          <button type="button" title="Move down" data-action="move-shot" data-id="${escapeHtml(shot.id)}" data-direction="1" ${index === ordered.length - 1 ? "disabled" : ""}>Down</button>
          <button type="button" data-action="remove-shot" data-id="${escapeHtml(shot.id)}">Remove</button>
        </div>
      </li>
    `).join("");

    return `
      <section class="stream-panel">
        ${renderPanelHeader(titleText, `${ordered.length} shots`)}
        ${ordered.length === 0 ? '<div class="empty">No images selected.</div>' : ""}
        <ul class="order-list">${rows}</ul>
        ${renderPreview(ordered)}
      </section>
    `;
  }

  function renderClientSelect(shot, className = "") {
    const options = [
      `<option value="">no client</option>`,
      ...state.clients.map((client) => (
        `<option value="${escapeHtml(client.id)}" ${shot.clientId === client.id ? "selected" : ""}>${escapeHtml(client.name)}</option>`
      ))
    ].join("");

    return `
      <select class="${className}" data-field="shot.client" data-shot-id="${escapeHtml(shot.id)}" aria-label="Photo client">
        ${options}
      </select>
    `;
  }

  function renderPreview(shots) {
    const chunks = shots.slice(0, 4).map((shot, index) => {
      const client = clientName(shot.clientId);
      return `
        <div class="preview-shot">
          <img src="${escapeHtml(shot.imageUrl)}" alt="" />
          ${client ? `<span>${escapeHtml(client.toLowerCase())}</span>` : ""}
        </div>
        ${index < Math.min(shots.length, 4) - 1 ? `
          <div class="preview-separator">
            <strong>LIREAUTOURDUMONDE</strong>
            <span>commercial photography project</span>
          </div>
        ` : ""}
      `;
    }).join("");

    return `
      <div class="public-preview">
        <div class="preview-mark">${escapeHtml((workingC?.id || workingPitch?.parentC || "c").toUpperCase())}</div>
        ${chunks}
      </div>
    `;
  }

  function renderShotSearch(context) {
    const selected = selectedShotIds();
    const map = shotMap();
    const visibleShots = searchIds.length
      ? searchIds.map((id) => map.get(id)).filter(Boolean)
      : state.shots;

    const tiles = visibleShots.map((shot) => {
      const isSelected = selected.has(shot.id);
      return `
        <button
          type="button"
          class="shot-tile${isSelected ? " selected" : ""}"
          data-action="add-shot"
          data-id="${escapeHtml(shot.id)}"
          ${isSelected ? "disabled" : ""}
        >
          <img src="${escapeHtml(shot.thumbUrl)}" alt="" />
          <span>${escapeHtml(shot.filename)}</span>
          <small>${escapeHtml(clientName(shot.clientId) || "no client")}</small>
        </button>
      `;
    }).join("");

    return `
      <section class="search-panel" data-context="${escapeHtml(context)}">
        ${renderPanelHeader("Bank search", `${state.shots.length} shots`)}
        <div class="search-row">
          <input data-field="search.query" placeholder="natural search" />
          <button type="button" data-action="search">Search</button>
        </div>
        <div class="shot-grid">${tiles || '<div class="empty">Upload JPEGs in Shot Bank first.</div>'}</div>
      </section>
    `;
  }

  function renderShotBank() {
    const needle = bankFilter.toLowerCase();
    const filtered = state.shots.filter((shot) => shot.filename.toLowerCase().includes(needle));
    const rows = filtered.map((shot) => `
      <article class="bank-shot">
        <img src="${escapeHtml(shot.thumbUrl)}" alt="" />
        <div>
          <strong>${escapeHtml(shot.filename)}</strong>
          <span>unused since ${formatDate(shot.unusedSince)}</span>
          ${renderClientSelect(shot, "bank-client-select")}
        </div>
        <button type="button" class="danger" data-action="delete-shot" data-id="${escapeHtml(shot.id)}">Delete</button>
      </article>
    `).join("");

    return `
      <section class="bank-page">
        <div class="bank-tools">
          <label class="upload-box">
            <input type="file" accept="image/jpeg,.jpg,.jpeg" multiple data-field="upload" />
            Upload JPEGs
          </label>
          <input value="${escapeHtml(bankFilter)}" data-field="bank.filter" placeholder="filename filter" />
        </div>
        ${renderUploadProgress()}
        ${renderClientBank()}
        <div class="bank-grid">${rows || '<div class="empty">No shots in bank yet.</div>'}</div>
      </section>
    `;
  }

  function renderUploadProgress() {
    if (!uploadState.active) return "";
    return `
      <div class="upload-progress" role="progressbar" aria-valuenow="${uploadState.percent}" aria-valuemin="0" aria-valuemax="100">
        <div>
          <span>${escapeHtml(uploadState.label)}</span>
          <span>${uploadState.percent}%</span>
        </div>
        <progress value="${uploadState.percent}" max="100"></progress>
      </div>
    `;
  }

  function renderClientBank() {
    const chips = state.clients.map((client) => `<span>${escapeHtml(client.name)}</span>`).join("");
    return `
      <section class="client-bank">
        <div class="mini-header">
          <strong>Client bank</strong>
          <span>${state.clients.length}</span>
        </div>
        <form class="client-add" data-action="add-client">
          <input name="name" placeholder="new client name" autocomplete="off" />
          <button type="submit">Add client</button>
        </form>
        <div class="client-chips">${chips}</div>
      </section>
    `;
  }

  function setError(nextError) {
    error = nextError;
    status = "";
  }

  async function runTask(task, pendingLabel, doneLabel) {
    try {
      status = pendingLabel || "";
      error = "";
      render();
      await task();
      if (doneLabel) status = doneLabel;
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : String(caught));
    } finally {
      render();
    }
  }

  function updateFeatured(scope, clientId, checked) {
    const targetObject = scope === "c" ? workingC : workingPitch;
    if (!targetObject) return;

    const current = new Set(targetObject.featuredClientIds || []);
    if (checked && current.size >= 5 && !current.has(clientId)) {
      setError("Featured clients limit is 5.");
      render();
      return;
    }
    if (checked) current.add(clientId);
    else current.delete(clientId);
    targetObject.featuredClientIds = Array.from(current).slice(0, 5);
    error = "";
    render();
  }

  function updateField(field, value, checked, element) {
    if (field === "bank.filter") {
      bankFilter = value;
      render();
      return;
    }

    if (field === "c.published" && workingC) workingC.published = checked;
    if (field === "c.description" && workingC) workingC.description = value;
    if (field === "c.featuredClientIds") updateFeatured("c", element.dataset.clientId, checked);

    if (field === "pitch.published" && workingPitch) workingPitch.published = checked;
    if (field === "pitch.allowLireautourRootLink" && workingPitch) workingPitch.allowLireautourRootLink = checked;
    if (field === "pitch.allowCRootLink" && workingPitch) workingPitch.allowCRootLink = checked;
    if (field === "pitch.description" && workingPitch) workingPitch.description = value;
    if (field === "pitch.featuredClientIds") updateFeatured("pitch", element.dataset.clientId, checked);
  }

  function uploadFiles(files) {
    return new Promise((resolve, reject) => {
      const data = new FormData();
      Array.from(files).forEach((file) => data.append("shots[]", file));

      const xhr = new XMLHttpRequest();
      xhr.open("POST", "./api.php?action=upload");
      xhr.setRequestHeader("X-CSRF-Token", csrfToken);

      xhr.upload.addEventListener("progress", (event) => {
        if (!event.lengthComputable) return;
        const percent = Math.max(1, Math.min(100, Math.round((event.loaded / event.total) * 100)));
        uploadState = {
          active: true,
          percent,
          label: percent >= 100 ? "Processing JPEGs" : "Uploading JPEGs"
        };
        render();
      });

      xhr.addEventListener("load", () => {
        if (xhr.status >= 200 && xhr.status < 300) {
          try {
            resolve(JSON.parse(xhr.responseText));
          } catch {
            reject(new Error("Upload response was not valid JSON."));
          }
        } else {
          reject(new Error(xhr.responseText || `Upload failed with ${xhr.status}`));
        }
      });

      xhr.addEventListener("error", () => reject(new Error("Upload failed.")));
      xhr.addEventListener("abort", () => reject(new Error("Upload aborted.")));

      uploadState = { active: true, percent: 0, label: "Preparing upload" };
      render();
      xhr.send(data);
    });
  }

  app.addEventListener("input", (event) => {
    const field = event.target?.dataset?.field;
    if (!field || field === "shot.client") return;
    updateField(field, event.target.value, event.target.checked, event.target);
  });

  app.addEventListener("change", (event) => {
    const field = event.target?.dataset?.field;
    if (!field) return;

    if (field === "upload") {
      const files = event.target.files;
      if (!files || files.length === 0) return;

      runTask(async () => {
        state = normalizeState(await uploadFiles(files));
        hydrateWorking();
        uploadState = { active: false, percent: 0, label: "" };
      }, "Uploading JPEGs", "Upload complete");
      return;
    }

    if (field === "shot.client") {
      const shotId = event.target.dataset.shotId;
      const clientId = event.target.value;
      state.shots = state.shots.map((shot) => shot.id === shotId ? { ...shot, clientId } : shot);
      runTask(async () => {
        const saved = await postJson("save-shot-client", { shotId, clientId });
        state.shots = state.shots.map((shot) => shot.id === saved.id ? saved : shot);
      }, "Saving client", "Client linked");
      return;
    }

    updateField(field, event.target.value, event.target.checked, event.target);
  });

  app.addEventListener("submit", (event) => {
    const pitchForm = event.target.closest("form[data-action='create-pitch']");
    const clientForm = event.target.closest("form[data-action='add-client']");

    if (pitchForm) {
      event.preventDefault();
      const formData = new FormData(pitchForm);
      const payload = {
        parentC: String(formData.get("parentC") || "c1"),
        slug: String(formData.get("slug") || "")
      };

      runTask(async () => {
        const pitch = await postJson("create-pitch", payload);
        state.pitches = [pitch, ...state.pitches.filter((item) => item.id !== pitch.id)];
        target = { type: "pitch", id: pitch.id };
        hydrateWorking();
      }, "Creating pitch", "Pitch created");
      return;
    }

    if (clientForm) {
      event.preventDefault();
      const name = String(new FormData(clientForm).get("name") || "").trim();
      if (!name) return;

      runTask(async () => {
        const client = await postJson("add-client", { name });
        if (!state.clients.some((item) => item.id === client.id)) {
          state.clients = [...state.clients, client];
        }
      }, "Adding client", "Client added");
    }
  });

  app.addEventListener("click", (event) => {
    const button = event.target.closest("[data-action]");
    if (!button || !app.contains(button)) return;

    const action = button.dataset.action;

    if (action === "target") {
      const type = button.dataset.targetType;
      target = type === "bank" ? { type: "bank" } : { type, id: button.dataset.id };
      status = "";
      error = "";
      hydrateWorking();
      render();
      return;
    }

    if (action === "sync") {
      runTask(async () => refreshState(), "Refreshing", "State refreshed");
      return;
    }

    if (action === "save-c" && workingC) {
      runTask(async () => {
        const saved = await postJson("save-c", workingC);
        state.cProfiles = state.cProfiles.map((profile) => profile.id === saved.id ? saved : profile);
        workingC = cloneC(saved);
      }, "Saving C", `${workingC.label} saved`);
      return;
    }

    if (action === "save-pitch" && workingPitch) {
      runTask(async () => {
        const saved = await postJson("save-pitch", workingPitch);
        state.pitches = state.pitches.map((pitch) => pitch.id === saved.id ? saved : pitch);
        workingPitch = clonePitch(saved);
      }, "Saving pitch", `${workingPitch.parentC.toUpperCase()} / ${workingPitch.slug} saved`);
      return;
    }

    if (action === "delete-pitch" && workingPitch) {
      const confirmed = window.confirm(`Delete ${workingPitch.parentC.toUpperCase()} / ${workingPitch.slug}? Images will stay in the bank.`);
      if (!confirmed) return;

      runTask(async () => {
        const parentC = workingPitch.parentC;
        state = normalizeState(await postJson("delete-pitch", { id: workingPitch.id }));
        target = { type: "c", id: parentC };
        hydrateWorking();
      }, "Deleting pitch", "Pitch deleted");
      return;
    }

    if (action === "review-pitch" && workingPitch) {
      const reviewAction = button.dataset.reviewAction;
      runTask(async () => {
        state = normalizeState(await postJson("review-pitch", { id: workingPitch.id, reviewAction }));
        hydrateWorking();
      }, "Saving review", "Review updated");
      return;
    }

    if (action === "remove-shot") {
      const id = button.dataset.id;
      setShotIds(activeShotIds().filter((shotId) => shotId !== id));
      render();
      return;
    }

    if (action === "move-shot") {
      const id = button.dataset.id;
      const direction = Number(button.dataset.direction || 0);
      setShotIds(moveShot(activeShotIds(), id, direction));
      render();
      return;
    }

    if (action === "add-shot") {
      const id = button.dataset.id;
      if (workingC && !workingC.shotIds.includes(id)) workingC.shotIds.push(id);
      if (workingPitch && !workingPitch.shotIds.includes(id)) workingPitch.shotIds.push(id);
      render();
      return;
    }

    if (action === "search") {
      const panel = button.closest(".search-panel");
      const query = panel?.querySelector("[data-field='search.query']")?.value || "";
      const context = panel?.dataset.context || "";

      runTask(async () => {
        const result = await postJson("search", { query, context });
        searchIds = result.shotIds || [];
      }, "Searching", "Search complete");
      return;
    }

    if (action === "delete-shot") {
      const id = button.dataset.id;
      const shot = state.shots.find((item) => item.id === id);
      if (!shot) return;

      const affected = affectedPages(id);
      const confirmed = window.confirm(
        affected.length
          ? `${shot.filename} is used in ${affected.join(", ")}. Delete everywhere?`
          : `Delete ${shot.filename}?`
      );
      if (!confirmed) return;

      runTask(async () => {
        state = normalizeState(await postJson("delete-shot", { id }));
        hydrateWorking();
      }, "Deleting shot", "Shot deleted");
    }
  });

  app.addEventListener("dragstart", (event) => {
    const item = event.target.closest("[data-drag-shot]");
    if (!item) return;
    draggingId = item.dataset.dragShot;
    event.dataTransfer.effectAllowed = "move";
  });

  app.addEventListener("dragover", (event) => {
    if (event.target.closest("[data-drop-shot]")) {
      event.preventDefault();
    }
  });

  app.addEventListener("drop", (event) => {
    const item = event.target.closest("[data-drop-shot]");
    if (!item || !draggingId) return;
    event.preventDefault();

    setShotIds(reorder(activeShotIds(), draggingId, item.dataset.dropShot));
    draggingId = "";
    render();
  });

  refreshState()
    .catch((caught) => {
      setError(
        `${caught instanceof Error ? caught.message : String(caught)}. If this page is opened without PHP, api.php cannot run. Upload it to PHP hosting or open through a local PHP server.`
      );
    })
    .finally(() => {
      loading = false;
      render();
    });
})();
