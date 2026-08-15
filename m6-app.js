(() => {
  "use strict";

  const app = document.getElementById("app");
  if (!app) return;

  const C_IDS = ["c1", "c2", "c3", "c4", "c5"];
  const C_LABELS = { c1: "C1 INT", c2: "C2 ARC", c3: "C3 OUT", c4: "C4 FOD", c5: "C5 PRT" };
  const C_TOPICS = { c1: "INTERIOR", c2: "ARCHITECTURE", c3: "OUTDOOR", c4: "FOOD", c5: "PORTRAIT" };
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
  const demoMode = document.querySelector('meta[name="lireautour-demo"]')?.content === "true";
  const filePicker = document.createElement("input");
  filePicker.type = "file";
  filePicker.accept = "image/jpeg,image/png,image/tiff,.jpg,.jpeg,.png,.tif,.tiff";
  filePicker.multiple = true;
  filePicker.hidden = true;
  document.body.append(filePicker);

  let route = parseRoute(location.hash);
  let mobileCMenuOpen = false;
  let state = demoMode ? makeDemoState() : emptyState();
  let disk = demoMode ? makeDemoDisk() : null;
  let loading = !demoMode;
  let toastTimer = 0;
  let toastLeaveTimer = 0;
  let createBusy = false;
  let createStage = "";
  let createName = "";
  let createToken = "";
  let photoWall = null;
  let uploadBusy = false;
  let cSaveVersion = 0;

  function emptyState() {
    return {
      shots: [],
      cProfiles: C_IDS.map((id) => ({ id, topic: C_TOPICS[id], published: false, description: "", shotIds: [] })),
      previews: [],
      session: { identity: "Anton P." },
      dashboard: { newComments: [], checked: [], expired: [] }
    };
  }

  function escapeHtml(value) {
    return String(value ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function parseRoute(hash) {
    const value = String(hash || "").replace(/^#\/?/, "");
    const parts = value.split("/").filter(Boolean);
    if (parts[0] === "previews") return { page: "previews" };
    if (parts[0] === "preview" && parts[1]) return { page: "preview", id: decodeURIComponent(parts.slice(1).join("/")) };
    if (parts[0] === "c" && C_IDS.includes(parts[1])) return { page: "c", cId: parts[1] };
    return { page: "main" };
  }

  function routeHash(next) {
    if (next.page === "previews") return "#previews";
    if (next.page === "preview") return `#preview/${encodeURIComponent(next.id)}`;
    if (next.page === "c") return `#c/${next.cId}`;
    return "#main";
  }

  function go(next) {
    const hash = typeof next === "string" ? next : routeHash(next);
    const menuWasOpen = mobileCMenuOpen;
    mobileCMenuOpen = false;
    if (location.hash === hash) {
      if (menuWasOpen) render();
      return;
    }
    location.hash = hash;
  }

  function normalizeState(input) {
    const next = input && typeof input === "object" ? input : emptyState();
    const base = emptyState();
    next.shots = Array.isArray(next.shots) ? next.shots : [];
    next.previews = Array.isArray(next.previews) ? next.previews : [];
    next.session = next.session && typeof next.session === "object" ? next.session : base.session;
    next.dashboard = next.dashboard && typeof next.dashboard === "object" ? next.dashboard : state.dashboard || base.dashboard;
    next.dashboard.newComments = Array.isArray(next.dashboard.newComments) ? next.dashboard.newComments : [];
    next.dashboard.checked = Array.isArray(next.dashboard.checked) ? next.dashboard.checked : [];
    next.dashboard.expired = Array.isArray(next.dashboard.expired) ? next.dashboard.expired : [];
    const profiles = Array.isArray(next.cProfiles) ? next.cProfiles : [];
    next.cProfiles = C_IDS.map((id) => {
      const profile = profiles.find((item) => item.id === id) || {};
      return {
        ...profile,
        id,
        topic: C_TOPICS[id],
        published: Boolean(profile.published),
        description: String(profile.description || ""),
        shotIds: Array.isArray(profile.shotIds) ? [...profile.shotIds] : []
      };
    });
    next.previews = next.previews.map((preview) => ({
      ...preview,
      clientName: String(preview.clientName || "Untitled"),
      shotIds: Array.isArray(preview.shotIds) ? [...preview.shotIds] : [],
      comments: Array.isArray(preview.comments) ? [...preview.comments] : [],
      published: preview.published !== false,
      expirationPausedAt: preview.expirationPausedAt || null,
      showWatermark: preview.showWatermark !== false,
      revoked: Boolean(preview.revoked)
    }));
    return next;
  }

  function mergeState(next) {
    const dashboard = state.dashboard;
    state = normalizeState(next);
    if (!next?.dashboard && dashboard) state.dashboard = dashboard;
  }

  async function request(action, options = {}) {
    if (demoMode) return demoRequest(action, options);
    const response = await fetch(`./api.php?action=${encodeURIComponent(action)}`, {
      credentials: "same-origin",
      ...options
    });
    if (response.status === 401) {
      location.assign("./login.php");
      throw new Error("Authentication required.");
    }
    const contentType = response.headers.get("content-type") || "";
    const payload = contentType.includes("application/json")
      ? await response.json().catch(() => null)
      : await response.text();
    if (!response.ok) {
      const message = typeof payload === "string" ? payload : payload?.message;
      throw new Error(message || `Request failed with ${response.status}.`);
    }
    return payload;
  }

  function postJson(action, payload) {
    return request(action, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
      body: JSON.stringify(payload)
    });
  }

  async function loadState({ acknowledgeDashboard = false, quiet = false } = {}) {
    if (!quiet) {
      loading = true;
      render();
    }
    try {
      const [nextState, nextDisk] = await Promise.all([
        request(acknowledgeDashboard ? "dashboard-state" : "state"),
        request("yandex-status").catch(() => null)
      ]);
      mergeState(nextState);
      if (nextDisk) disk = nextDisk;
    } catch (error) {
      showToast(error.message || "Could not load M6.", "error", 5000);
    } finally {
      loading = false;
      render();
    }
  }

  function shotMap() {
    return new Map(state.shots.map((shot) => [shot.id, shot]));
  }

  function liveCount() {
    return state.cProfiles.filter((profile) => profile.published).length;
  }

  function freeDiskLabel() {
    const bytes = Number(disk?.yandexStorage?.freeBytes || 0);
    if (!disk?.connected) return "Not connected";
    if (!bytes) return "—";
    return `${(bytes / 1_000_000_000).toFixed(1)}GB`;
  }

  function identityLabel() {
    const value = String(state.session?.identity || "Anton P.").trim();
    if (!value) return "Anton P.";
    const parts = value.split(/\s+/);
    if (parts.length < 2) return value;
    return `${parts[0]} ${parts[1].slice(0, 1)}.`;
  }

  function chrome(content, mode) {
    const activeC = route.page === "c" ? route.cId : "";
    return `
      <div class="m6-shell m6-shell--${escapeHtml(mode)}${mobileCMenuOpen ? " is-c-menu-open" : ""}">
        <button type="button" class="m6-brand m6-persistent" data-route="main">Lireautour</button>
        <p class="m6-counter m6-counter--live m6-persistent">C-pages live<br>${liveCount()}/5</p>
        <p class="m6-counter m6-counter--disk m6-persistent">Disk space left<br>${escapeHtml(freeDiskLabel())}</p>
        <nav class="m6-menu" aria-label="Admin sections">
          <button type="button" class="m6-menu__previews" data-route="previews">Previews</button>
          <button type="button" class="m6-menu__c-pages" data-action="toggle-c-menu" aria-expanded="${mobileCMenuOpen}">C-pages</button>
          <button type="button" class="m6-menu__editing" disabled title="Editing is not available">Editing</button>
        </nav>
        <nav class="m6-c-nav" aria-label="C-pages">
          ${C_IDS.map((id) => `<button type="button" data-route="c/${id}"${activeC === id ? ' aria-current="page"' : ""}>${C_LABELS[id]}</button>`).join("")}
        </nav>
        <p class="m6-user">${escapeHtml(identityLabel())}</p>
        <main class="m6-page">${content}</main>
      </div>
      <div class="m6-toast" role="status" aria-live="polite"></div>
    `;
  }

  function renderMain() {
    const dashboard = state.dashboard || {};
    const comments = dashboard.newComments || [];
    const checked = dashboard.checked || [];
    const expired = dashboard.expired || [];
    const commentMarkup = comments.length
      ? comments.map((item) => `<button type="button" class="m6-event-link" data-route="preview/${escapeHtml(encodeURIComponent(item.id))}">${escapeHtml(item.count)} on ${escapeHtml(item.name)}</button>`).join("")
      : `<span class="m6-event-copy">—</span>`;
    const checkedMarkup = checked.length
      ? checked.map((item) => `<button type="button" class="m6-event-link" data-route="preview/${escapeHtml(encodeURIComponent(item.id))}">${escapeHtml(item.name)}</button>`).join("")
      : `<span class="m6-event-copy">—</span>`;
    const expiredMarkup = expired.length
      ? expired.map((item) => `<button type="button" class="m6-event-link" data-route="preview/${escapeHtml(encodeURIComponent(item.id))}">${escapeHtml(item.name)}</button>`).join("")
      : `<span class="m6-event-copy">—</span>`;
    return chrome(`
      <section class="m6-main-events" aria-label="New activity since the previous dashboard visit">
        <span>Comms</span><div class="m6-main-events__value">${commentMarkup}</div>
        <span>Checked</span><div class="m6-main-events__value">${checkedMarkup}</div>
        <span>Expired</span><div class="m6-main-events__value">${expiredMarkup}</div>
      </section>
    `, "main");
  }

  function previewPhotoCount(preview) {
    return Number.isFinite(Number(preview.photoCount)) ? Number(preview.photoCount) : preview.shotIds.length;
  }

  function previewIsExpired(preview) {
    const value = Date.parse(preview.expiresAt || "");
    const pausedAt = Date.parse(preview.expirationPausedAt || "");
    const clock = Number.isFinite(pausedAt) ? pausedAt : Date.now();
    return Number.isFinite(value) && value <= clock;
  }

  function previewIsAvailable(preview) {
    return preview.published && !preview.revoked && !previewIsExpired(preview) && preview.syncStatus === "ready";
  }

  function expiryLabel(preview) {
    if (!preview.readyAt || !preview.expiresAt) return preview.syncStatus === "error" ? "Needs attention" : "Creating";
    const pausedAt = Date.parse(preview.expirationPausedAt || "");
    const clock = Number.isFinite(pausedAt) ? pausedAt : Date.now();
    const remaining = Date.parse(preview.expiresAt) - clock;
    if (!Number.isFinite(remaining) || remaining <= 0) return "Expired";
    const hours = Math.max(1, Math.ceil(remaining / 3_600_000));
    return `${hours} ${hours === 1 ? "hr" : "hrs"} left`;
  }

  function expiryShortLabel(preview) {
    return expiryLabel(preview).replace(/ left$/, "");
  }

  function renderPreviewRow(preview) {
    const available = previewIsAvailable(preview);
    const disabledControl = previewIsExpired(preview) || preview.revoked || preview.syncStatus !== "ready";
    const syncLabel = preview.syncStatus === "syncing" ? "Fetching…" : "Re-sync";
    return `
      <article class="m6-preview-row" data-preview-id="${escapeHtml(preview.id)}">
        <button type="button" class="m6-preview-name" data-route="preview/${escapeHtml(encodeURIComponent(preview.id))}">${escapeHtml(preview.clientName)}</button>
        <p class="m6-preview-stats">${previewPhotoCount(preview)} photos<br>${preview.comments.length} comments</p>
        <div class="m6-preview-access">
          <button type="button" class="m6-action${available ? "" : " is-muted"}" data-action="toggle-preview" data-id="${escapeHtml(preview.id)}" aria-pressed="${available}"${disabledControl ? " disabled" : ""}>${available ? "Available" : "Disabled"}</button>
          <button type="button" class="m6-action" data-action="delete-preview" data-id="${escapeHtml(preview.id)}">Delete</button>
        </div>
        <div class="m6-preview-sync">
          <button type="button" class="m6-action" data-action="sync-preview" data-id="${escapeHtml(preview.id)}"${preview.syncStatus === "syncing" ? " disabled" : ""}>${syncLabel}</button>
          <button type="button" class="m6-action${preview.showWatermark ? "" : " is-muted"}" data-action="toggle-watermark" data-id="${escapeHtml(preview.id)}" aria-pressed="${preview.showWatermark}">Watermarks ${preview.showWatermark ? "on" : "off"}</button>
        </div>
        <p class="m6-preview-checked">${preview.listChecked ?? Boolean(preview.lastVisitedAt) ? "Checked" : ""}</p>
        <p class="m6-preview-expiry">${available ? "Available" : "Disabled"}<br>${escapeHtml(expiryLabel(preview))}</p>
      </article>
    `;
  }

  function renderPreviews() {
    let previews = [...state.previews].sort((a, b) => String(b.createdAt || "").localeCompare(String(a.createdAt || "")));
    if (demoMode && window.matchMedia("(max-width: 767px)").matches) {
      const mobileOrder = ["preview-slc", "preview-aleph", "preview-sberbank", "preview-fili"];
      previews = mobileOrder.map((id) => previews.find((preview) => preview.id === id)).filter(Boolean);
    }
    return chrome(`
      <form class="m6-create-form${createBusy ? " is-busy" : ""}" data-form="create-preview">
        <input class="m6-create-form__name" name="clientName" value="${escapeHtml(createName)}" placeholder="Name" autocomplete="off" ${createBusy ? "readonly" : "required"} aria-label="Preview name" />
        <input class="m6-create-form__token" name="diskToken" value="${escapeHtml(createToken)}" placeholder="Disk folder" autocomplete="off" spellcheck="false" ${createBusy ? "readonly" : "required"} aria-label="Yandex Disk folder token" />
        <button type="submit" class="m6-action m6-create-form__submit"${createBusy ? " disabled" : ""}>${escapeHtml(createStage || "Create preview")}</button>
      </form>
      <section class="m6-preview-list" aria-label="Previews">
        ${previews.length ? previews.map(renderPreviewRow).join("") : `<p class="m6-empty">No previews</p>`}
      </section>
    `, "previews");
  }

  function renderPreviewDetail() {
    const preview = state.previews.find((item) => item.id === route.id);
    if (!preview) return chrome(`<p class="m6-preview-title">Preview not found</p>`, "preview");
    const shots = shotMap();
    const comments = preview.comments
      .map((comment) => ({ ...comment, shot: shots.get(comment.shotId) }))
      .filter((comment) => comment.shot);
    const available = previewIsAvailable(preview);
    return chrome(`
      <h1 class="m6-preview-title">${escapeHtml(preview.clientName)}</h1>
      <p class="m6-preview-detail-status">${preview.lastVisitedAt ? "Checked" : ""}</p>
      <p class="m6-preview-detail-expiry">${escapeHtml(expiryShortLabel(preview))}</p>
      <p class="m6-preview-overview">${previewPhotoCount(preview)} photos</p>
      <div class="m6-preview-controls">
        <button type="button" class="m6-action${available ? "" : " is-muted"}" data-action="toggle-preview" data-id="${escapeHtml(preview.id)}" aria-pressed="${available}"${previewIsExpired(preview) || preview.revoked || preview.syncStatus !== "ready" ? " disabled" : ""}>${available ? "Available" : "Disabled"}</button>
        <button type="button" class="m6-action" data-action="delete-preview" data-id="${escapeHtml(preview.id)}">Delete</button>
      </div>
      <div class="m6-preview-detail-ops">
        <button type="button" class="m6-action" data-action="sync-preview" data-id="${escapeHtml(preview.id)}"${preview.syncStatus === "syncing" ? " disabled" : ""}>${preview.syncStatus === "syncing" ? "Fetching…" : "Re-sync"}</button>
        <button type="button" class="m6-action${preview.showWatermark ? "" : " is-muted"}" data-action="toggle-watermark" data-id="${escapeHtml(preview.id)}" aria-pressed="${preview.showWatermark}">Watermarks ${preview.showWatermark ? "on" : "off"}</button>
      </div>
      <section class="m6-comments" aria-label="Comments">
        <h2>Comments</h2>
        ${comments.length ? comments.map((comment) => `
          <button type="button" class="m6-comment-row" data-comment-shot="${escapeHtml(comment.shot.id)}" data-photo-src="${escapeHtml(comment.shot.imageUrl || comment.shot.thumbUrl || "")}">
            <span class="m6-comment-row__filename">${escapeHtml(String(comment.shot.filename || "").replace(/\.[^.]+$/, ""))}</span>
            <span class="m6-comment-row__text">${escapeHtml(comment.text)}</span>
          </button>
        `).join("") : ""}
      </section>
      <figure class="m6-comment-photo" data-comment-photo style="--m6-comment-photo-row: ${4 + comments.length}"><img alt="" /></figure>
    `, "preview");
  }

  function renderCPage() {
    const profile = state.cProfiles.find((item) => item.id === route.cId);
    if (!profile) return chrome(`<p class="m6-c-meta">C-page not found</p>`, "c");
    return chrome(`
      <div class="m6-c-meta">
        <span>${Number.isFinite(Number(profile.photoCount)) ? Number(profile.photoCount) : profile.shotIds.length} photos</span>
        <button type="button" class="m6-action" data-action="choose-c-photos"${uploadBusy ? " disabled" : ""}>${uploadBusy ? "Uploading…" : "Add from storage"}</button>
      </div>
      <div class="m6-c-actions">
        <button type="button" class="m6-action${profile.published ? "" : " is-muted"}" data-action="toggle-c" aria-pressed="${profile.published}">${profile.published ? "Available" : "Disabled"}</button>
        <button type="button" class="m6-action" data-action="randomize-c"${profile.shotIds.length < 2 ? " disabled" : ""}>Randomize</button>
      </div>
      <section class="m6-photo-region" aria-label="C-page photos">
        <div class="m6-photo-wall" data-photo-wall></div>
      </section>
    `, "c");
  }

  function render() {
    if (photoWall) {
      photoWall.destroy();
      photoWall = null;
    }
    if (loading) {
      app.innerHTML = `<div class="m6-boot">Lireautour</div>`;
      return;
    }
    if (route.page === "previews") app.innerHTML = renderPreviews();
    else if (route.page === "preview") app.innerHTML = renderPreviewDetail();
    else if (route.page === "c") app.innerHTML = renderCPage();
    else app.innerHTML = renderMain();
    restoreToast();
    afterRender();
  }

  function afterRender() {
    if (route.page === "c") {
      const root = app.querySelector("[data-photo-wall]");
      const profile = state.cProfiles.find((item) => item.id === route.cId);
      if (root && profile) {
        photoWall = new ViewportPhotoField(root, state.shots, profile.shotIds, (nextIds, previousIds) => {
          profile.shotIds = [...nextIds];
          void persistC(profile, previousIds);
        });
      }
    }
    if (route.page === "preview") {
      app.querySelectorAll("[data-photo-src]").forEach((row) => {
        const image = new Image();
        image.src = row.dataset.photoSrc || "";
      });
    }
  }

  let toastState = null;

  function showToast(message, tone = "success", duration = 2300) {
    window.clearTimeout(toastTimer);
    window.clearTimeout(toastLeaveTimer);
    toastState = { message: String(message), tone };
    restoreToast();
    toastTimer = window.setTimeout(() => {
      const node = document.querySelector(".m6-toast");
      node?.classList.add("is-leaving");
      node?.classList.remove("is-visible");
      toastLeaveTimer = window.setTimeout(() => {
        toastState = null;
        if (node) node.textContent = "";
      }, 520);
    }, duration);
  }

  function restoreToast() {
    const node = document.querySelector(".m6-toast");
    if (!node || !toastState) return;
    node.textContent = toastState.message;
    node.dataset.tone = toastState.tone;
    node.classList.remove("is-leaving");
    requestAnimationFrame(() => node.classList.add("is-visible"));
  }

  function findPreview(id) {
    return state.previews.find((preview) => preview.id === id);
  }

  function updatePreview(saved) {
    const index = state.previews.findIndex((preview) => preview.id === saved.id);
    if (index >= 0) state.previews[index] = normalizeState({ ...emptyState(), previews: [saved] }).previews[0];
    else state.previews.unshift(saved);
  }

  function yandexToken(value) {
    let text = String(value || "").trim().replace(/[),.;]+$/g, "");
    const match = text.match(/(?:disk\.yandex\.[^/]+|yadi\.sk)\/d\/([^/?#]+)/i);
    if (match) return decodeURIComponent(match[1]);
    if (/^[\p{L}\p{N}_-]{4,160}$/u.test(text)) return text;
    return text;
  }

  function yandexUrl(token) {
    return `https://disk.yandex.ru/d/${encodeURIComponent(token)}`;
  }

  async function copyText(value) {
    try {
      await navigator.clipboard.writeText(value);
      return true;
    } catch {
      const input = document.createElement("textarea");
      input.value = value;
      input.style.position = "fixed";
      input.style.opacity = "0";
      document.body.append(input);
      input.select();
      const copied = document.execCommand("copy");
      input.remove();
      return copied;
    }
  }

  async function createPreview(form) {
    if (createBusy) return;
    const data = new FormData(form);
    createName = String(data.get("clientName") || "").trim();
    createToken = yandexToken(data.get("diskToken"));
    if (!createName || !/^[\p{L}\p{N}_-]{4,160}$/u.test(createToken)) {
      showToast("Enter a name and a valid Yandex Disk folder.", "error", 4200);
      return;
    }
    createBusy = true;
    createStage = "Fetching…";
    render();
    const timers = [
      window.setTimeout(() => { createStage = "Processing…"; render(); }, 900),
      window.setTimeout(() => { createStage = "Creating preview…"; render(); }, 2600)
    ];
    try {
      const created = await postJson("create-preview", { clientName: createName, folderUrl: yandexUrl(createToken) });
      updatePreview(created);
      const next = await postJson("sync-preview", { id: created.id });
      mergeState(next);
      const ready = findPreview(created.id);
      if (!ready || ready.syncStatus !== "ready") {
        throw new Error(ready?.syncError || "Preview could not be created.");
      }
      await copyText(ready.publicUrl);
      createName = "";
      createToken = "";
      showToast("Created and copied to clipboard");
    } catch (error) {
      showToast(error.message || "Could not create the preview.", "error", 5500);
    } finally {
      timers.forEach((timer) => window.clearTimeout(timer));
      createBusy = false;
      createStage = "";
      render();
    }
  }

  async function savePreviewField(id, patch, successMessage = null, optimisticPatch = patch) {
    const preview = findPreview(id);
    if (!preview) return;
    const before = { ...preview };
    Object.assign(preview, optimisticPatch);
    render();
    try {
      const saved = await postJson("save-preview", { id, ...patch });
      updatePreview(saved);
      render();
      if (successMessage) showToast(successMessage);
    } catch (error) {
      updatePreview(before);
      render();
      showToast(error.message || "Could not update the preview.", "error", 5000);
    }
  }

  function togglePreviewAvailability(preview) {
    const willPublish = !preview.published;
    const optimistic = { published: willPublish };
    if (!willPublish && preview.readyAt) {
      optimistic.expirationPausedAt = new Date().toISOString();
    } else if (willPublish && preview.expirationPausedAt) {
      const pausedAt = Date.parse(preview.expirationPausedAt);
      const expiresAt = Date.parse(preview.expiresAt || "");
      const resumedAt = Date.now();
      if (Number.isFinite(pausedAt) && Number.isFinite(expiresAt)) {
        optimistic.expiresAt = new Date(expiresAt + Math.max(0, resumedAt - pausedAt)).toISOString();
      }
      optimistic.expirationPausedAt = null;
    }
    void savePreviewField(preview.id, { published: willPublish }, null, optimistic);
  }

  async function syncPreview(id) {
    const preview = findPreview(id);
    if (!preview) return;
    preview.syncStatus = "syncing";
    render();
    try {
      const next = await postJson("sync-preview", { id });
      mergeState(next);
      const synced = findPreview(id);
      if (synced?.syncStatus === "error") throw new Error(synced.syncError || "Re-sync failed.");
      showToast("Preview re-synced");
    } catch (error) {
      showToast(error.message || "Re-sync failed.", "error", 5200);
    } finally {
      render();
    }
  }

  async function deletePreview(id) {
    if (!window.confirm("Delete this preview permanently?")) return;
    try {
      const next = await postJson("delete-preview", { id });
      mergeState(next);
      if (route.page === "preview" && route.id === id) go("#previews");
      else render();
      showToast("Preview deleted");
    } catch (error) {
      showToast(error.message || "Could not delete the preview.", "error", 5000);
    }
  }

  async function persistC(profile, previousIds = null) {
    const version = ++cSaveVersion;
    const desiredIds = [...profile.shotIds];
    try {
      const saved = await postJson("save-c", {
        id: profile.id,
        published: profile.published,
        description: profile.description,
        shotIds: desiredIds
      });
      if (version === cSaveVersion) Object.assign(profile, saved, { shotIds: [...saved.shotIds] });
    } catch (error) {
      if (version === cSaveVersion && previousIds) {
        profile.shotIds = [...previousIds];
        render();
      }
      showToast(error.message || "Could not save the C-page.", "error", 5000);
    }
  }

  function randomizeC() {
    const profile = state.cProfiles.find((item) => item.id === route.cId);
    if (!profile || profile.shotIds.length < 2) return;
    const previous = [...profile.shotIds];
    for (let index = profile.shotIds.length - 1; index > 0; index -= 1) {
      const randomIndex = Math.floor(Math.random() * (index + 1));
      [profile.shotIds[index], profile.shotIds[randomIndex]] = [profile.shotIds[randomIndex], profile.shotIds[index]];
    }
    photoWall?.setOrder(profile.shotIds, true);
    void persistC(profile, previous);
  }

  async function toggleC() {
    const profile = state.cProfiles.find((item) => item.id === route.cId);
    if (!profile) return;
    const previous = profile.published;
    profile.published = !profile.published;
    try {
      render();
      const saved = await postJson("save-c", {
        id: profile.id,
        published: profile.published,
        description: profile.description,
        shotIds: profile.shotIds
      });
      Object.assign(profile, saved, { shotIds: [...saved.shotIds] });
    } catch (error) {
      profile.published = previous;
      render();
      showToast(error.message || "Could not update the C-page.", "error", 5000);
    }
  }

  function validateFiles(files) {
    if (!files.length) return "Choose one or more photos.";
    if (files.length > 30) return "Choose no more than 30 photos at once.";
    const supported = /\.(?:jpe?g|png|tiff?)$/i;
    if (files.some((file) => !String(file.type || "").startsWith("image/") && !supported.test(file.name || ""))) return "Only JPEG, PNG and TIFF images are supported.";
    if (files.some((file) => Number(file.size || 0) > 200 * 1024 * 1024)) return "Each photo must be no larger than 200 MB.";
    return "";
  }

  function uploadOne(file, cId, progress) {
    return new Promise((resolve, reject) => {
      const form = new FormData();
      form.append("shots[]", file);
      form.append("targetC", cId);
      const xhr = new XMLHttpRequest();
      xhr.open("POST", "./api.php?action=upload");
      xhr.timeout = 900000;
      xhr.setRequestHeader("X-CSRF-Token", csrfToken);
      xhr.upload.addEventListener("progress", (event) => {
        if (event.lengthComputable) progress(event.loaded / Math.max(1, event.total));
      });
      xhr.addEventListener("load", () => {
        if (xhr.status < 200 || xhr.status >= 300) {
          reject(new Error(xhr.responseText || "Upload failed."));
          return;
        }
        try { resolve(JSON.parse(xhr.responseText)); }
        catch { reject(new Error("The server returned an invalid upload response.")); }
      });
      xhr.addEventListener("error", () => reject(new Error("Upload failed.")));
      xhr.addEventListener("timeout", () => reject(new Error("Upload timed out.")));
      xhr.send(form);
    });
  }

  async function waitForImports() {
    for (;;) {
      const status = await request("yandex-status");
      disk = status;
      if (Number(status.activeCount || 0) < 1) return;
      showToast(`${status.activeCount} photo${status.activeCount === 1 ? "" : "s"} processing`, "success", 1800);
      await new Promise((resolve) => window.setTimeout(resolve, 1300));
    }
  }

  async function uploadCFiles(files) {
    const selected = [...files];
    const issue = validateFiles(selected);
    if (issue) {
      showToast(issue, "error", 4800);
      return;
    }
    const profile = state.cProfiles.find((item) => item.id === route.cId);
    if (!profile || uploadBusy) return;
    uploadBusy = true;
    render();
    try {
      if (demoMode) {
        selected.forEach((file, index) => {
          const id = `demo-upload-${Date.now()}-${index}`;
          state.shots.push({ id, filename: file.name, width: 1600, height: index % 3 === 0 ? 2100 : 1100, imageUrl: URL.createObjectURL(file), thumbUrl: "" });
          profile.shotIds.push(id);
        });
        showToast(`${selected.length} photo${selected.length === 1 ? "" : "s"} added`);
      } else {
        let completed = 0;
        for (const file of selected) {
          await uploadOne(file, profile.id, (value) => {
            const percent = Math.round(((completed + value) / selected.length) * 100);
            showToast(`Uploading ${percent}%`, "success", 1500);
          });
          completed++;
        }
        showToast("Processing photos", "success", 1800);
        await waitForImports();
        const next = await request("state");
        mergeState(next);
        showToast(`${selected.length} photo${selected.length === 1 ? "" : "s"} added`);
      }
    } catch (error) {
      showToast(error.message || "Could not add the photos.", "error", 6000);
    } finally {
      uploadBusy = false;
      render();
    }
  }

  function showComment(row) {
    const figure = app.querySelector("[data-comment-photo]");
    if (!figure) return;
    const shell = figure.closest(".m6-shell");
    if (shell && !shell.classList.contains("is-comment-focused")) shell.scrollTop = 0;
    shell?.classList.add("is-comment-focused");
    app.querySelectorAll("[data-comment-shot]").forEach((node) => node.classList.toggle("is-active", node === row));
    const image = figure.querySelector("img");
    if (image && image.src !== row.dataset.photoSrc) image.src = row.dataset.photoSrc || "";
    figure.classList.add("is-visible");
  }

  function clearComment() {
    const shell = app.querySelector(".m6-shell");
    const figure = app.querySelector("[data-comment-photo]");
    app.querySelectorAll("[data-comment-shot]").forEach((node) => node.classList.remove("is-active"));
    figure?.classList.remove("is-visible");
    figure?.querySelector("img")?.removeAttribute("src");
    shell?.classList.remove("is-comment-focused");
    if (shell) shell.scrollTop = 0;
  }

  app.addEventListener("click", (event) => {
    const commentRow = event.target.closest("[data-comment-shot]");
    if (commentRow) {
      event.preventDefault();
      showComment(commentRow);
      return;
    }

    const commentIsOpen = Boolean(app.querySelector(".m6-shell--preview.is-comment-focused"));
    const clickedControl = event.target.closest("[data-route], [data-action], input, a");
    if (commentIsOpen && !clickedControl) {
      clearComment();
      return;
    }

    const routeNode = event.target.closest("[data-route]");
    if (routeNode) {
      event.preventDefault();
      const value = routeNode.dataset.route;
      if (value === "main") go("#main");
      else if (value === "previews") go("#previews");
      else if (value.startsWith("preview/")) go(`#preview/${value.slice(8)}`);
      else if (value.startsWith("c/")) go(`#c/${value.slice(2)}`);
      return;
    }

    const action = event.target.closest("[data-action]");
    if (!action) return;
    if (action.dataset.action === "toggle-c-menu") {
      mobileCMenuOpen = !mobileCMenuOpen;
      render();
      return;
    }
    const id = action.dataset.id || "";
    if (action.dataset.action === "toggle-preview") {
      const preview = findPreview(id);
      if (preview) togglePreviewAvailability(preview);
    } else if (action.dataset.action === "toggle-watermark") {
      const preview = findPreview(id);
      if (preview) void savePreviewField(id, { showWatermark: !preview.showWatermark });
    } else if (action.dataset.action === "sync-preview") void syncPreview(id);
    else if (action.dataset.action === "delete-preview") void deletePreview(id);
    else if (action.dataset.action === "toggle-c") void toggleC();
    else if (action.dataset.action === "randomize-c") randomizeC();
    else if (action.dataset.action === "choose-c-photos") filePicker.click();
  });

  app.addEventListener("submit", (event) => {
    const form = event.target.closest('[data-form="create-preview"]');
    if (!form) return;
    event.preventDefault();
    void createPreview(form);
  });

  app.addEventListener("input", (event) => {
    const input = event.target;
    if (input.name === "clientName") createName = input.value;
    if (input.name === "diskToken") createToken = input.value;
  });

  app.addEventListener("paste", (event) => {
    const input = event.target.closest('input[name="diskToken"]');
    if (!input) return;
    event.preventDefault();
    createToken = yandexToken(event.clipboardData?.getData("text") || "");
    input.value = createToken;
  });

  app.addEventListener("focusout", (event) => {
    const input = event.target.closest('input[name="diskToken"]');
    if (input) {
      createToken = yandexToken(input.value);
      input.value = createToken;
    }
    const row = event.target.closest("[data-comment-shot]");
    if (row && !event.relatedTarget?.closest?.("[data-comment-shot]")) {
      const hovered = app.querySelector("[data-comment-shot]:hover");
      if (hovered) showComment(hovered);
      else clearComment();
    }
  });

  app.addEventListener("pointerover", (event) => {
    const row = event.target.closest("[data-comment-shot]");
    if (row) showComment(row);
  });

  app.addEventListener("pointerout", (event) => {
    const row = event.target.closest("[data-comment-shot]");
    if (!row || row.contains(event.relatedTarget)) return;
    if (event.pointerType === "touch") return;
    const nextRow = event.relatedTarget?.closest?.("[data-comment-shot]");
    if (nextRow) showComment(nextRow);
    else if (document.activeElement !== row) clearComment();
  });

  app.addEventListener("focusin", (event) => {
    const row = event.target.closest("[data-comment-shot]");
    if (row) showComment(row);
  });

  filePicker.addEventListener("change", () => {
    const files = [...(filePicker.files || [])];
    filePicker.value = "";
    if (route.page === "c" && files.length) void uploadCFiles(files);
  });

  window.addEventListener("hashchange", () => {
    mobileCMenuOpen = false;
    route = parseRoute(location.hash);
    if (demoMode) render();
    else void loadState({ acknowledgeDashboard: route.page === "main" });
  });

  class ViewportPhotoField {
    constructor(root, allShots, order, onChange) {
      this.root = root;
      this.region = root.closest(".m6-photo-region");
      this.shots = new Map(allShots.map((shot) => [shot.id, shot]));
      this.order = order.filter((id) => this.shots.has(id));
      this.onChange = onChange;
      this.placements = new Map();
      this.lastLayout = null;
      this.drag = null;
      this.raf = 0;
      this.resizeObserver = new ResizeObserver(() => this.schedule());
      this.resizeObserver.observe(this.region);
      this.renderItems();
      this.schedule();
    }

    destroy() {
      cancelAnimationFrame(this.raf);
      this.resizeObserver.disconnect();
    }

    setOrder(order, animate = true) {
      this.order = order.filter((id) => this.shots.has(id));
      this.renderItems();
      if (!animate) this.root.classList.add("is-initial");
      this.layout();
      this.root.classList.remove("is-initial");
    }

    renderItems() {
      const existing = new Map([...this.root.querySelectorAll("[data-photo-id]")].map((node) => [node.dataset.photoId, node]));
      const fragment = document.createDocumentFragment();
      this.order.forEach((id) => {
        const shot = this.shots.get(id);
        let item = existing.get(id);
        if (!item) {
          item = document.createElement("button");
          item.type = "button";
          item.className = "m6-photo-item";
          item.dataset.photoId = id;
          item.setAttribute("aria-label", `Reorder ${shot.filename || "photo"}`);
          const image = document.createElement("img");
          image.src = shot.thumbUrl || shot.imageUrl || "";
          image.alt = "";
          image.draggable = false;
          image.addEventListener("load", () => this.schedule());
          item.append(image);
          item.addEventListener("pointerdown", (event) => this.pointerDown(event, item));
        }
        fragment.append(item);
      });
      this.root.replaceChildren(fragment);
    }

    ratio(id) {
      const shot = this.shots.get(id) || {};
      const width = Number(shot.width || 0);
      const height = Number(shot.height || 0);
      return width > 0 && height > 0 ? height / width : 0.75;
    }

    evaluate(width, gap, heightLimit) {
      const placements = [];
      let column = 0;
      let columnBottom = 0;
      let fieldHeight = 0;
      let overflow = false;
      this.order.forEach((id) => {
        const height = width * this.ratio(id);
        if (height > heightLimit + 0.5) overflow = true;
        if (columnBottom > 0 && columnBottom + gap + height > heightLimit + 0.5) {
          column += 1;
          columnBottom = 0;
        }
        const y = columnBottom > 0 ? columnBottom + gap : 0;
        placements.push({ id, x: column * (width + gap), y, width, height });
        columnBottom = y + height;
        fieldHeight = Math.max(fieldHeight, columnBottom);
      });
      const columns = placements.length ? column + 1 : 0;
      return {
        columns,
        width,
        fieldWidth: columns ? width * columns + gap * (columns - 1) : 0,
        fieldHeight,
        heightLimit,
        overflow,
        placements
      };
    }

    bestLayout(availableWidth, availableHeight) {
      if (!this.order.length) return { columns: 0, width: 0, fieldWidth: 0, fieldHeight: 0, placements: [] };
      const gap = 8;
      let low = 0.01;
      let high = availableWidth;
      let best = this.evaluate(low, gap, availableHeight);
      for (let iteration = 0; iteration < 36; iteration++) {
        const width = (low + high) / 2;
        const candidate = this.evaluate(width, gap, availableHeight);
        const fits = !candidate.overflow
          && candidate.fieldWidth <= availableWidth + 0.5
          && candidate.fieldHeight <= availableHeight + 0.5;
        if (fits) {
          best = candidate;
          low = width;
        } else {
          high = width;
        }
      }
      return best;
    }

    schedule() {
      cancelAnimationFrame(this.raf);
      this.raf = requestAnimationFrame(() => this.layout());
    }

    layout() {
      const bounds = this.region.getBoundingClientRect();
      if (!bounds.width || !bounds.height) return;
      const locked = this.drag?.lockedLayout || null;
      const result = locked
        ? this.evaluate(locked.width, 8, locked.heightLimit)
        : this.bestLayout(bounds.width, bounds.height);
      const fieldWidth = locked ? locked.fieldWidth : result.fieldWidth;
      const fieldHeight = locked ? locked.fieldHeight : result.fieldHeight;
      this.root.style.width = `${fieldWidth}px`;
      this.root.style.height = `${fieldHeight}px`;
      if (!locked) {
        this.lastLayout = {
          columns: result.columns,
          width: result.width,
          fieldWidth: result.fieldWidth,
          fieldHeight: result.fieldHeight,
          heightLimit: bounds.height
        };
      }
      this.placements.clear();
      result.placements.forEach((placement) => {
        this.placements.set(placement.id, placement);
        const item = this.root.querySelector(`[data-photo-id="${CSS.escape(placement.id)}"]`);
        if (!item || this.drag?.id === placement.id) return;
        item.style.width = `${placement.width}px`;
        item.style.height = `${placement.height}px`;
        item.style.transform = `translate3d(${placement.x}px, ${placement.y}px, 0)`;
      });
      if (this.drag) this.positionDragged(this.drag.lastEvent);
    }

    pointerDown(event, item) {
      if (event.button !== 0 || this.drag) return;
      const id = item.dataset.photoId;
      const placement = this.placements.get(id);
      if (!placement) return;
      event.preventDefault();
      item.setPointerCapture(event.pointerId);
      const rootBounds = this.root.getBoundingClientRect();
      const slots = this.order.map((slotId, index) => {
        const slot = this.placements.get(slotId);
        return {
          index,
          x: slot.x + slot.width / 2,
          y: slot.y + slot.height / 2
        };
      });
      this.drag = {
        id,
        item,
        pointerId: event.pointerId,
        previous: [...this.order],
        grabX: event.clientX - rootBounds.left - placement.x,
        grabY: event.clientY - rootBounds.top - placement.y,
        startX: event.clientX,
        startY: event.clientY,
        targetIndex: this.order.indexOf(id),
        slots,
        lockedLayout: this.lastLayout ? { ...this.lastLayout } : null,
        moved: false,
        lastEvent: event
      };
      item.classList.add("is-dragging");
      item.addEventListener("pointermove", this.boundMove = (next) => this.pointerMove(next));
      item.addEventListener("pointerup", this.boundUp = (next) => this.pointerUp(next));
      item.addEventListener("pointercancel", this.boundUp);
    }

    positionDragged(event) {
      if (!this.drag || !event) return;
      const bounds = this.root.getBoundingClientRect();
      const placement = this.placements.get(this.drag.id);
      const x = event.clientX - bounds.left - this.drag.grabX;
      const y = event.clientY - bounds.top - this.drag.grabY;
      this.drag.item.style.width = `${placement.width}px`;
      this.drag.item.style.height = `${placement.height}px`;
      this.drag.item.style.transform = `translate3d(${x}px, ${y}px, 0) scale(1.025)`;
    }

    pointerMove(event) {
      if (!this.drag || event.pointerId !== this.drag.pointerId) return;
      this.drag.lastEvent = event;
      if (Math.hypot(event.clientX - this.drag.startX, event.clientY - this.drag.startY) > 4) this.drag.moved = true;
      this.positionDragged(event);
      if (!this.drag.moved) return;
      const bounds = this.root.getBoundingClientRect();
      const pointerX = event.clientX - bounds.left;
      const pointerY = event.clientY - bounds.top;
      let nearest = null;
      let nearestDistance = Infinity;
      this.drag.slots.forEach((slot) => {
        const distance = Math.hypot(pointerX - slot.x, pointerY - slot.y);
        if (distance < nearestDistance) {
          nearest = slot;
          nearestDistance = distance;
        }
      });
      if (!nearest) return;
      if (nearest.index === this.drag.targetIndex) return;
      const currentTarget = this.drag.slots[this.drag.targetIndex];
      const currentDistance = currentTarget
        ? Math.hypot(pointerX - currentTarget.x, pointerY - currentTarget.y)
        : Infinity;
      if (nearestDistance + 14 >= currentDistance) return;
      this.drag.targetIndex = nearest.index;
      const nextOrder = this.order.filter((id) => id !== this.drag.id);
      nextOrder.splice(Math.min(nearest.index, nextOrder.length), 0, this.drag.id);
      if (nextOrder.join("|") === this.order.join("|")) return;
      this.order = nextOrder;
      this.layout();
    }

    pointerUp(event) {
      if (!this.drag || event.pointerId !== this.drag.pointerId) return;
      const { item, previous, moved } = this.drag;
      item.removeEventListener("pointermove", this.boundMove);
      item.removeEventListener("pointerup", this.boundUp);
      item.removeEventListener("pointercancel", this.boundUp);
      item.classList.remove("is-dragging");
      this.drag = null;
      this.layout();
      if (moved && previous.join("|") !== this.order.join("|")) this.onChange([...this.order], previous);
    }
  }

  function makeDemoDisk() {
    return { connected: true, yandexStorage: { freeBytes: 12_300_000_000 }, activeCount: 0 };
  }

  function makeDemoState() {
    const imageNames = [
      "Untitled Capture0468.jpg", "_DSF9597.jpg", "_DSF9583.jpg", "DSCF5608.jpg", "DSCF2173.jpg", "DSCF9998.jpg",
      "DSCF4264.JPG", "DSCF5378.jpg", "DSCF7584.jpg", "Untitled Capture1824.jpg", "_DSF9637.jpg", "DSCF4259.JPG",
      "DSCF6466.jpg", "Untitled Capture0482.JPG", "DSCF7383.jpg", "DSCF8703.jpg", "bogema1933.jpg", "Untitled Capture1420 1.jpg",
      "DSCF6276.jpg", "_DSF9557.jpg", "_DSF9580.jpg", "Untitled Capture1371.jpg", "DSCF5409.jpg", "DSCF8663.jpg"
    ];
    const shots = imageNames.map((name, index) => ({
      id: `demo-shot-${index + 1}`,
      filename: index === 2 ? "DSCF5333.jpg" : index === 3 ? "DSCF5344.jpg" : name,
      width: index % 5 === 0 ? 1500 : index % 4 === 0 ? 2600 : 2400,
      height: index % 5 === 0 ? 2200 : index % 4 === 0 ? 1200 : 1600,
      imageUrl: encodeURI(`./land/int/stuff/src/${name}`),
      thumbUrl: encodeURI(`./land/int/stuff/src/${name}`),
      uploadedAt: new Date(Date.now() - index * 3_600_000).toISOString()
    }));
    const now = Date.now();
    const future = (hours) => new Date(now + hours * 3_600_000).toISOString();
    const past = (hours) => new Date(now - hours * 3_600_000).toISOString();
    const previews = [
      { id: "preview-svetholl", clientName: "Svetholl", photoCount: 102, shotIds: shots.slice(0, 10).map((shot) => shot.id), comments: [], published: true, showWatermark: true, syncStatus: "ready", readyAt: past(0.1), createdAt: past(0.2), expiresAt: future(24), lastVisitedAt: past(0.05), publicUrl: "https://lireautour.ru/preview.php?token=Svetholl" },
      { id: "preview-slc", clientName: "Slc web", photoCount: 95, shotIds: shots.slice(1, 11).map((shot) => shot.id), comments: [], published: true, showWatermark: true, syncStatus: "ready", readyAt: past(22), createdAt: past(22.2), expiresAt: future(2), lastVisitedAt: past(1), listChecked: true, publicUrl: "https://lireautour.ru/preview.php?token=Slc_web" },
      { id: "preview-aleph", clientName: "Aleph Stone", photoCount: 24, shotIds: shots.slice(2, 12).map((shot) => shot.id), comments: [
        { shotId: shots[2].id, text: "Окна засвечены", createdAt: past(3), updatedAt: past(2) },
        { shotId: shots[3].id, text: "Тени провалены", createdAt: past(2), updatedAt: past(1) }
      ], published: true, showWatermark: false, syncStatus: "ready", readyAt: past(2), createdAt: past(2.2), expiresAt: future(22), lastVisitedAt: past(1), listChecked: false, publicUrl: "https://lireautour.ru/preview.php?token=Aleph_stone" },
      { id: "preview-sberbank", clientName: "Sberbank", photoCount: 43, shotIds: shots.slice(4, 14).map((shot) => shot.id), comments: [], published: true, showWatermark: false, syncStatus: "ready", readyAt: past(9), createdAt: past(9.2), expiresAt: future(15), lastVisitedAt: past(0.5), listChecked: true, publicUrl: "https://lireautour.ru/preview.php?token=Sberbank" },
      { id: "preview-fili", clientName: "Fili", photoCount: 118, shotIds: shots.slice(5, 15).map((shot) => shot.id), comments: Array.from({ length: 5 }, (_, index) => ({ shotId: shots[5 + index].id, text: `Comment ${index + 1}`, createdAt: past(5), updatedAt: past(4) })), published: true, showWatermark: true, syncStatus: "ready", readyAt: past(1), createdAt: past(1.2), expiresAt: future(23), lastVisitedAt: null, listChecked: false, publicUrl: "https://lireautour.ru/preview.php?token=Fili" }
    ];
    return normalizeState({
      shots,
      cProfiles: C_IDS.map((id, index) => ({ id, topic: C_TOPICS[id], published: index < 3, description: "", photoCount: id === "c3" ? 118 : undefined, shotIds: index === 0 ? shots.map((shot) => shot.id) : shots.slice(index, index + 8).map((shot) => shot.id) })),
      previews,
      session: { identity: "Anton P." },
      dashboard: {
        newComments: [{ id: "preview-aleph", name: "Aleph", count: 2, at: past(1) }],
        checked: [{ id: "preview-sberbank", name: "Sberbank", at: past(0.5) }, { id: "preview-svetholl", name: "Svetholl", at: past(0.05) }],
        expired: [{ id: "preview-aleph", name: "Aleph", at: past(1) }, { id: "preview-slc", name: "Slc", at: past(2) }]
      }
    });
  }

  async function demoRequest(action, options = {}) {
    await new Promise((resolve) => window.setTimeout(resolve, action === "sync-preview" ? 1400 : 120));
    const input = options.body && typeof options.body === "string" ? JSON.parse(options.body) : {};
    if (action === "state" || action === "dashboard-state") return JSON.parse(JSON.stringify(state));
    if (action === "yandex-status") return JSON.parse(JSON.stringify(disk));
    if (action === "create-preview") {
      const id = `preview-${Date.now()}`;
      return { id, clientName: input.clientName, photoCount: 102, shotIds: [], comments: [], published: false, showWatermark: true, syncStatus: "pending", readyAt: null, createdAt: new Date().toISOString(), expiresAt: null, lastVisitedAt: null, publicUrl: `https://lireautour.ru/preview.php?token=${encodeURIComponent(input.clientName)}` };
    }
    if (action === "sync-preview") {
      const preview = findPreview(input.id);
      if (preview) {
        preview.shotIds = state.shots.slice(0, 12).map((shot) => shot.id);
        preview.syncStatus = "ready";
        preview.readyAt = new Date().toISOString();
        preview.expiresAt = new Date(Date.now() + 24 * 3_600_000).toISOString();
        preview.published = true;
      }
      return JSON.parse(JSON.stringify(state));
    }
    if (action === "save-preview") return { ...findPreview(input.id), ...input };
    if (action === "delete-preview") {
      state.previews = state.previews.filter((preview) => preview.id !== input.id);
      return JSON.parse(JSON.stringify(state));
    }
    if (action === "save-c") {
      const profile = state.cProfiles.find((item) => item.id === input.id);
      Object.assign(profile, input, { shotIds: [...input.shotIds] });
      return JSON.parse(JSON.stringify(profile));
    }
    return JSON.parse(JSON.stringify(state));
  }

  if (demoMode) render();
  else void loadState({ acknowledgeDashboard: route.page === "main" });
})();
