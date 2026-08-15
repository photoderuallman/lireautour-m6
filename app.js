(() => {
  "use strict";

  const C_IDS = ["c1", "c2", "c3", "c4", "c5"];
  const C_TOPICS = {
    c1: "INTERIOR",
    c2: "ARCHITECTURE",
    c3: "OUTDOOR",
    c4: "FOOD",
    c5: "PORTRAIT"
  };
  const C_DESCRIPTIONS = {
    c1: "Interiors shaped by space, material, light and exact perspective.",
    c2: "Architecture read through form, scale, context and the life around it.",
    c3: "Landscape, public space and structures in conversation with weather and place.",
    c4: "Food, hospitality and the atmosphere around a table.",
    c5: "Portraits of people at work, in place and without unnecessary performance."
  };
  const app = document.getElementById("app");
  if (!app) return;

  const galleryUploadInput = document.createElement("input");
  galleryUploadInput.type = "file";
  galleryUploadInput.accept = "image/jpeg,image/png,image/tiff,.jpg,.jpeg,.png,.tif,.tiff";
  galleryUploadInput.multiple = true;
  galleryUploadInput.hidden = true;
  galleryUploadInput.setAttribute("aria-hidden", "true");
  galleryUploadInput.tabIndex = -1;
  document.body.append(galleryUploadInput);

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
  const demoMode = document.querySelector('meta[name="lireautour-demo"]')?.content === "true";
  const jsonHeaders = { "Content-Type": "application/json", "X-CSRF-Token": csrfToken };
  const DISK_SORT_STORAGE_KEY = "lireautour:disk-sort";
  const DISK_SORT_OPTIONS = new Set(["name-asc", "name-desc", "created-desc", "created-asc", "modified-desc", "modified-asc"]);
  const emptyState = {
    shots: [],
    clients: [],
    cProfiles: [],
    pitches: [],
    previews: [],
    session: {},
    passkeys: { items: [], activeCount: 0, canRevoke: false }
  };

  let state = demoMode ? makeDemoState() : { ...emptyState };
  let route = parseRoute(window.location.hash);
  let draft = null;
  let savedDraft = "";
  let loading = !demoMode;
  let draggingShotId = "";
  let toastTimer = 0;
  let importPollTimer = 0;

  const ui = {
    navOpen: false,
    saving: false,
    toast: null,
    frameFilter: "",
    pickerFilter: "",
    pickerOpen: false,
    pickerSelection: new Set(),
    pitchModalOpen: false,
    previewFormOpen: false,
    previewCreating: false,
    previewStage: "",
    previewStageTone: "",
    uploadActive: false,
    uploadProgress: 0,
    uploadCurrent: 0,
    uploadTotal: 0,
    uploadStage: "",
    importPolling: false,
    appliedReadyCount: null,
    pendingStateRefresh: false,
    backgroundRenderPending: false,
    diskStatus: null,
    diskLoading: false,
    diskBrowserOpen: false,
    diskListing: null,
    diskFilter: "",
    diskSort: storedDiskSort(),
    diskClientId: "",
    diskSelection: new Map(),
    diskFolders: new Map(),
    diskError: "",
    diskImporting: false,
    diskConnecting: false
  };

  const icons = {
    overview: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 3h5v5H3zM12 3h5v5h-5zM3 12h5v5H3zM12 12h5v5h-5z"/></svg>',
    frames: '<svg viewBox="0 0 20 20" aria-hidden="true"><rect x="2.75" y="3.25" width="14.5" height="13.5" rx="1.75"/><path d="m5 14 3.5-3.5 2.25 2.25 1.75-1.75L15 14M13.75 7.25h.01"/></svg>',
    clients: '<svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="7.25" cy="7" r="2.75"/><path d="M2.75 16c.35-3 1.85-4.5 4.5-4.5s4.15 1.5 4.5 4.5M12.75 5.25a2.5 2.5 0 0 1 0 4.75M13.25 12c2.35.15 3.67 1.48 4 4"/></svg>',
    previews: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M2.5 10s2.7-4.5 7.5-4.5 7.5 4.5 7.5 4.5-2.7 4.5-7.5 4.5S2.5 10 2.5 10Z"/><circle cx="10" cy="10" r="2.25"/></svg>',
    settings: '<svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="10" cy="10" r="2.75"/><path d="M10 2.5v2M10 15.5v2M17.5 10h-2M4.5 10h-2M15.3 4.7l-1.4 1.4M6.1 13.9l-1.4 1.4M15.3 15.3l-1.4-1.4M6.1 6.1 4.7 4.7"/></svg>',
    add: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 3v14M3 10h14"/></svg>',
    upload: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 13V3M6.5 6.5 10 3l3.5 3.5M3 12.5V17h14v-4.5"/></svg>',
    arrow: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10h12M12 6l4 4-4 4"/></svg>',
    back: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M16 10H4M8 6l-4 4 4 4"/></svg>',
    copy: '<svg viewBox="0 0 20 20" aria-hidden="true"><rect x="6.5" y="6.5" width="10" height="10" rx="1.75"/><path d="M13.5 6.5V5.25A1.75 1.75 0 0 0 11.75 3.5h-6.5A1.75 1.75 0 0 0 3.5 5.25v6.5a1.75 1.75 0 0 0 1.75 1.75H6.5"/></svg>',
    close: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15"/></svg>',
    chevronUp: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 12.5 5-5 5 5"/></svg>',
    chevronDown: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5"/></svg>',
    remove: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10h12"/></svg>',
    more: '<svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="4" cy="10" r="1"/><circle cx="10" cy="10" r="1"/><circle cx="16" cy="10" r="1"/></svg>',
    menu: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 6h14M3 10h14M3 14h14"/></svg>',
    check: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="m4 10.5 3.5 3.5L16 5.5"/></svg>',
    sync: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M16 7V3.5L13.5 6A6.5 6.5 0 1 0 16 11"/></svg>',
    external: '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M11 4h5v5M16 4l-7 7M8 5H4.5A1.5 1.5 0 0 0 3 6.5v9A1.5 1.5 0 0 0 4.5 17h9a1.5 1.5 0 0 0 1.5-1.5V12"/></svg>',
    lock: '<svg viewBox="0 0 20 20" aria-hidden="true"><rect x="3.5" y="8" width="13" height="9" rx="2"/><path d="M6.5 8V6a3.5 3.5 0 0 1 7 0v2"/></svg>'
    ,disk: '<svg viewBox="0 0 20 20" aria-hidden="true"><ellipse cx="10" cy="4.5" rx="6.5" ry="2.5"/><path d="M3.5 4.5v5C3.5 10.9 6.4 12 10 12s6.5-1.1 6.5-2.5v-5M3.5 9.5v5C3.5 15.9 6.4 17 10 17s6.5-1.1 6.5-2.5v-5"/></svg>'
  };

  function escapeHtml(value) {
    return String(value ?? "")
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;")
      .replaceAll("'", "&#039;");
  }

  function normalizeText(value) {
    return String(value || "").trim().toLowerCase();
  }

  function storedDiskSort() {
    try {
      const value = window.localStorage.getItem(DISK_SORT_STORAGE_KEY) || "name-asc";
      return DISK_SORT_OPTIONS.has(value) ? value : "name-asc";
    } catch {
      return "name-asc";
    }
  }

  function rememberDiskSort(value) {
    if (!DISK_SORT_OPTIONS.has(value)) return;
    ui.diskSort = value;
    try {
      window.localStorage.setItem(DISK_SORT_STORAGE_KEY, value);
    } catch {
      // Sorting still works for this session when browser storage is blocked.
    }
  }

  function slugify(value) {
    return normalizeText(value)
      .replace(/[^a-z0-9-]+/g, "-")
      .replace(/^-+|-+$/g, "");
  }

  function previewName(value) {
    const cleaned = String(value || "")
      .trim()
      .replace(/\s+/gu, "_")
      .replace(/[^\p{L}\p{N}_-]+/gu, "")
      .replace(/_+/g, "_")
      .replace(/^[_-]+|[_-]+$/g, "");
    return cleaned || "Preview";
  }

  function dateLabel(value, fallback = "No expiry") {
    if (!value) return fallback;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return fallback;
    return new Intl.DateTimeFormat("en", { day: "2-digit", month: "short", year: "numeric" }).format(date);
  }

  function isoDate(value) {
    if (!value) return "";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return "";
    return date.toISOString().slice(0, 10);
  }

  function parseRoute(hash) {
    const parts = String(hash || "#overview")
      .replace(/^#\/?/, "")
      .split("/")
      .filter(Boolean)
      .map(decodeURIComponent);

    if (!parts.length || parts[0] === "overview") return { page: "overview" };
    if (["frames", "previews", "settings"].includes(parts[0])) return { page: parts[0] };
    if (parts[0] === "preview" && parts[1]) return { page: "preview", id: parts[1] };
    if (parts[0] === "c" && C_IDS.includes(parts[1])) {
      if (parts[2] === "pitch" && parts[3]) return { page: "pitch", cId: parts[1], id: parts[3] };
      return { page: "c", cId: parts[1] };
    }
    return { page: "overview" };
  }

  function routeHash(next) {
    if (next.page === "c") return `#c/${next.cId}`;
    if (next.page === "pitch") return `#c/${next.cId}/pitch/${encodeURIComponent(next.id)}`;
    if (next.page === "preview") return `#preview/${encodeURIComponent(next.id)}`;
    return `#${next.page}`;
  }

  function normalizeState(next) {
    const normalized = next && typeof next === "object" ? next : { ...emptyState };
    normalized.shots = Array.isArray(normalized.shots) ? normalized.shots : [];
    normalized.clients = Array.isArray(normalized.clients) ? normalized.clients : [];
    normalized.cProfiles = Array.isArray(normalized.cProfiles)
      ? normalized.cProfiles.filter((profile) => C_IDS.includes(profile.id))
      : [];
    normalized.pitches = Array.isArray(normalized.pitches)
      ? normalized.pitches.filter((pitch) => C_IDS.includes(pitch.parentC))
      : [];
    normalized.previews = Array.isArray(normalized.previews) ? normalized.previews : [];
    normalized.session = normalized.session && typeof normalized.session === "object" ? normalized.session : {};
    normalized.passkeys = normalized.passkeys && typeof normalized.passkeys === "object"
      ? normalized.passkeys
      : { items: [], activeCount: 0, canRevoke: false };
    normalized.passkeys.items = Array.isArray(normalized.passkeys.items) ? normalized.passkeys.items : [];

    normalized.cProfiles = C_IDS.map((id) => {
      const profile = normalized.cProfiles.find((item) => item.id === id) || {};
      return {
        id,
        label: id.toUpperCase(),
        topic: C_TOPICS[id],
        published: Boolean(profile.published),
        description: profile.description || C_DESCRIPTIONS[id],
        shotIds: [...(profile.shotIds || [])]
      };
    });

    normalized.pitches = normalized.pitches.map((pitch) => ({
      ...pitch,
      topic: C_TOPICS[pitch.parentC],
      slug: slugify(pitch.slug),
      description: pitch.description || "",
      shotIds: [...(pitch.shotIds || [])]
    }));

    normalized.previews = normalized.previews.map((preview) => ({
      ...preview,
      clientName: preview.clientName || "Untitled preview",
      shotIds: [...(preview.shotIds || [])],
      comments: Array.isArray(preview.comments) ? preview.comments : [],
      published: preview.published !== false,
      showWatermark: preview.showWatermark !== false,
      revoked: Boolean(preview.revoked),
      allowDownload: Boolean(preview.allowDownload)
    }));
    return normalized;
  }

  function cloneEntity(entity) {
    if (!entity) return null;
    return JSON.parse(JSON.stringify(entity));
  }

  function draftShape(value = draft) {
    if (!value) return null;
    if (route.page === "c") {
      return {
        id: value.id,
        published: Boolean(value.published),
        description: value.description || "",
        shotIds: [...(value.shotIds || [])]
      };
    }
    if (route.page === "pitch") {
      return {
        id: value.id,
        published: Boolean(value.published),
        allowLireautourRootLink: Boolean(value.allowLireautourRootLink),
        allowCRootLink: Boolean(value.allowCRootLink),
        description: value.description || "",
        shotIds: [...(value.shotIds || [])]
      };
    }
    if (route.page === "preview") {
      return {
        id: value.id,
        clientName: value.clientName || "",
        published: Boolean(value.published),
        showWatermark: value.showWatermark !== false,
        expiresAt: value.expiresAt || "",
        allowDownload: Boolean(value.allowDownload),
        shotIds: [...(value.shotIds || [])]
      };
    }
    return null;
  }

  function isDirty() {
    return Boolean(draft) && JSON.stringify(draftShape()) !== savedDraft;
  }

  function hydrateDraft() {
    if (route.page === "c") {
      draft = cloneEntity(state.cProfiles.find((profile) => profile.id === route.cId));
    } else if (route.page === "pitch") {
      draft = cloneEntity(state.pitches.find((pitch) => pitch.id === route.id));
      if (!draft) {
        route = { page: "c", cId: route.cId || "c1" };
        draft = cloneEntity(state.cProfiles.find((profile) => profile.id === route.cId));
      }
    } else if (route.page === "preview") {
      draft = cloneEntity(state.previews.find((preview) => preview.id === route.id));
      if (!draft) {
        route = { page: "previews" };
      }
    } else {
      draft = null;
    }
    savedDraft = JSON.stringify(draftShape());
    ui.pickerOpen = false;
    ui.pickerSelection = new Set();
    ui.pitchModalOpen = false;
  }

  async function request(action, options = {}) {
    if (demoMode) return demoRequest(action, options);
    const response = await fetch(`./api.php?action=${encodeURIComponent(action)}`, {
      credentials: "same-origin",
      ...options
    });
    if (response.status === 401) {
      window.location.assign("./login.php");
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
      headers: jsonHeaders,
      body: JSON.stringify(payload)
    });
  }

  async function loadState({ silent = false } = {}) {
    if (!silent) {
      loading = true;
      render();
    }
    try {
      state = normalizeState(await request("state"));
      hydrateDraft();
    } catch (error) {
      showToast(error.message || "Could not load the workspace.", "error", 5000);
    } finally {
      loading = false;
      render();
    }
  }

  function shotMap() {
    return new Map(state.shots.map((shot) => [shot.id, shot]));
  }

  function bankShots() {
    return state.shots.filter((shot) => shot.sourceType !== "preview-yandex" && !shot.protected);
  }

  function formatBytes(value) {
    const bytes = Number(value || 0);
    if (!Number.isFinite(bytes) || bytes <= 0) return "—";
    const units = ["B", "KB", "MB", "GB", "TB"];
    const index = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
    const amount = bytes / (1024 ** index);
    return `${amount >= 10 || index === 0 ? amount.toFixed(0) : amount.toFixed(1)} ${units[index]}`;
  }

  function formatQuota(value) {
    const bytes = Number(value || 0);
    const gigabytes = bytes / (1024 ** 3);
    if (!Number.isFinite(gigabytes) || gigabytes <= 0) return "—";
    return `${Math.round(gigabytes).toLocaleString("en-US")} GB`;
  }

  function diskSelectedCount() {
    return ui.diskSelection.size + ui.diskFolders.size;
  }

  async function loadDiskStatus({ silent = false } = {}) {
    if (ui.diskLoading) return;
    ui.diskLoading = true;
    if (!silent) render();
    try {
      const status = await request("yandex-status");
      ui.diskStatus = status;
      if (ui.appliedReadyCount === null) ui.appliedReadyCount = Number(status.readyCount || 0);
    } catch (error) {
      ui.diskError = error.message || "Could not read Disk status.";
    } finally {
      ui.diskLoading = false;
      render();
    }
  }

  async function applyImportStatus(status) {
    if (!status) return { statusChanged: false, stateChanged: false };
    const previouslyActive = hasActiveImports();
    const readyCount = Number(status.readyCount || 0);
    const previousFingerprint = JSON.stringify({
      readyCount: Number(ui.diskStatus?.readyCount || 0),
      activeCount: Number(ui.diskStatus?.activeCount || 0),
      jobs: (ui.diskStatus?.jobs || []).map((job) => [job.id, job.status, job.error])
    });
    if (ui.appliedReadyCount === null) ui.appliedReadyCount = Number(ui.diskStatus?.readyCount || 0);
    ui.diskStatus = status;
    const nextFingerprint = JSON.stringify({
      readyCount,
      activeCount: Number(status.activeCount || 0),
      jobs: (status.jobs || []).map((job) => [job.id, job.status, job.error])
    });
    let stateChanged = false;
    const finishedLastActiveJob = previouslyActive && !hasActiveImports();
    if (readyCount > Number(ui.appliedReadyCount || 0) || finishedLastActiveJob) {
      try {
        state = normalizeState(await request("state"));
        ui.appliedReadyCount = readyCount;
        ui.pendingStateRefresh = false;
        stateChanged = true;
      } catch {
        ui.pendingStateRefresh = true;
      }
    }
    return {
      statusChanged: previousFingerprint !== nextFingerprint,
      stateChanged
    };
  }

  async function loadDiskFolder(path = "disk:/") {
    ui.diskError = "";
    ui.diskLoading = true;
    render();
    try {
      ui.diskListing = await postJson("yandex-list", { path });
      ui.diskFilter = "";
    } catch (error) {
      ui.diskError = error.message || "Could not open this Disk folder.";
    } finally {
      ui.diskLoading = false;
      render();
    }
  }

  async function openDiskBrowser() {
    if (!ui.diskStatus) await loadDiskStatus({ silent: true });
    if (!ui.diskStatus?.configured) {
      showToast("Yandex Disk setup is not complete yet.", "error", 5000);
      return;
    }
    if (!ui.diskStatus?.connected) {
      showToast("Request a Yandex code, then paste it in Frames.", "error", 5000);
      window.requestAnimationFrame(() => app.querySelector('[data-yandex-code]')?.focus());
      return;
    }
    ui.diskBrowserOpen = true;
    ui.diskSelection = new Map();
    ui.diskFolders = new Map();
    ui.diskFilter = "";
    ui.diskClientId = "";
    ui.diskListing = null;
    await loadDiskFolder();
  }

  async function queueDiskImport() {
    if (ui.diskImporting || !diskSelectedCount()) return;
    ui.diskImporting = true;
    render();
    try {
      const result = await postJson("yandex-import", {
        items: [...ui.diskSelection.values()],
        folderPaths: [...ui.diskFolders.keys()],
        clientId: ui.diskClientId
      });
      await applyImportStatus(result.status);
      ui.diskBrowserOpen = false;
      ui.diskSelection = new Map();
      ui.diskFolders = new Map();
      const message = result.queued ? `${result.queued} photo${result.queued === 1 ? "" : "s"} queued.` : "Nothing new to import.";
      showToast(result.skipped ? `${message} ${result.skipped} duplicate${result.skipped === 1 ? "" : "s"} skipped.` : message);
    } catch (error) {
      showToast(error.message || "Could not queue import.", "error", 5000);
    } finally {
      ui.diskImporting = false;
      render();
    }
  }

  function hasActiveImports() {
    if (Number(ui.diskStatus?.activeCount || 0) > 0) return true;
    const jobs = Array.isArray(ui.diskStatus?.jobs) ? ui.diskStatus.jobs : [];
    return jobs.some((job) => !["Ready", "Error"].includes(job.status || "Queued"));
  }

  function scheduleImportPoll() {
    if (demoMode || route.page !== "frames" || (!hasActiveImports() && !ui.pendingStateRefresh)) {
      if (importPollTimer) window.clearTimeout(importPollTimer);
      importPollTimer = 0;
      return;
    }
    if (importPollTimer || ui.importPolling) return;
    importPollTimer = window.setTimeout(async () => {
      importPollTimer = 0;
      if (route.page !== "frames") return;
      ui.importPolling = true;
      try {
        const status = await request("yandex-status");
        const changes = await applyImportStatus(status);
        if (changes.statusChanged) updateDiskPanelLive();
        if (changes.stateChanged) requestBackgroundRender();
      } catch {
        // Keep background status refresh quiet; explicit actions still surface errors.
      } finally {
        ui.importPolling = false;
        scheduleImportPoll();
      }
    }, 3000);
  }

  function activeControlNeedsStability() {
    const active = document.activeElement;
    return Boolean(active && app.contains(active) && active.matches("input, textarea, select, [contenteditable='true']"));
  }

  function requestBackgroundRender() {
    if (ui.diskBrowserOpen || activeControlNeedsStability()) {
      ui.backgroundRenderPending = true;
      return;
    }
    ui.backgroundRenderPending = false;
    render();
  }

  function updateDiskPanelLive() {
    const connection = app.querySelector("[data-disk-connection]");
    if (connection) {
      connection.textContent = ui.diskStatus?.connected ? "Connected" : ui.diskStatus?.configured ? "Not connected" : "Setup incomplete";
      connection.classList.toggle("is-ready", Boolean(ui.diskStatus?.connected));
    }
    const jobs = app.querySelector("[data-disk-jobs]");
    if (jobs) jobs.innerHTML = renderDiskJobs(ui.diskStatus);
  }

  function clientMap() {
    return new Map(state.clients.map((client) => [client.id, client]));
  }

  function clientName(id) {
    return clientMap().get(id)?.name || "";
  }

  function shotClientName(shot) {
    return clientName(shot?.clientId) || shot?.clientName || "Unassigned";
  }

  function pageUsage(shotId) {
    const pages = [];
    state.cProfiles.forEach((profile) => {
      if ((profile.shotIds || []).includes(shotId)) pages.push(profile.id.toUpperCase());
    });
    state.pitches.forEach((pitch) => {
      if ((pitch.shotIds || []).includes(shotId)) pages.push(`${pitch.parentC.toUpperCase()} page`);
    });
    state.previews.forEach((preview) => {
      if ((preview.shotIds || []).includes(shotId)) pages.push(`${preview.clientName} preview`);
    });
    return pages;
  }

  function publicCUrl(cId) {
    return `https://${cId}.lireautour.ru/`;
  }

  function publicPitchUrl(pitch) {
    return `https://${pitch.parentC}.lireautour.ru/${encodeURIComponent(pitch.slug)}`;
  }

  function publicPreviewUrl(preview) {
    return `https://lireautour.ru/preview.php?token=${encodeURIComponent(preview.token || "")}`;
  }

  function currentTitle() {
    if (route.page === "overview") return "Studio desk";
    if (route.page === "frames") return "Frames";
    if (route.page === "previews") return "Previews";
    if (route.page === "settings") return "Access";
    if (route.page === "c") return `${route.cId.toUpperCase()} / ${draft?.topic || C_TOPICS[route.cId]}`;
    if (route.page === "pitch") return `${route.cId.toUpperCase()} / C-page`;
    if (route.page === "preview") return draft?.clientName || "Previews";
    return "LIREAUTOUR";
  }

  function navItem(page, label, icon) {
    const active = route.page === page || (page === "previews" && route.page === "preview");
    return `
      <button type="button" class="nav-item${active ? " is-active" : ""}" data-route="${page}">
        <span class="nav-icon">${icons[icon]}</span>
        <span>${label}</span>
      </button>
    `;
  }

  function renderSidebar() {
    const cItems = C_IDS.map((id) => {
      const profile = state.cProfiles.find((item) => item.id === id);
      const active = (route.page === "c" || route.page === "pitch") && route.cId === id;
      return `
        <button type="button" class="collection-link${active ? " is-active" : ""}" data-route="c/${id}">
          <strong>${id.toUpperCase()}</strong>
          <span>${escapeHtml(profile?.topic || C_TOPICS[id])}</span>
          <small class="tabular">${(profile?.shotIds || []).length}</small>
        </button>
      `;
    }).join("");

    const identity = state.session?.identity || "Admin";
    return `
      <aside class="sidebar${ui.navOpen ? " is-open" : ""}" aria-label="Admin navigation">
        <div class="sidebar-head">
          <button type="button" class="admin-brand" data-route="overview" aria-label="LIREAUTOUR admin home">
            <span class="admin-monogram">L/A</span>
            <span class="admin-brand-copy"><strong>LIREAUTOUR</strong><small>STUDIO INDEX</small></span>
          </button>
          <button type="button" class="icon-button sidebar-close" data-action="toggle-nav" aria-label="Close navigation">${icons.close}</button>
        </div>

        <nav class="sidebar-nav" aria-label="Workspace">
          ${navItem("overview", "Desk", "overview")}
          ${navItem("frames", "Frames", "frames")}
          ${navItem("previews", "Previews", "previews")}
        </nav>

        <div class="sidebar-section">
          <p class="sidebar-label">C-PAGES</p>
          <nav class="collection-nav" aria-label="C-pages">${cItems}</nav>
        </div>

        <div class="sidebar-foot">
          ${navItem("settings", "Access", "settings")}
          <div class="identity-row">
            <span class="identity-avatar">${escapeHtml(identity.slice(0, 1).toUpperCase())}</span>
            <span><strong>${escapeHtml(identity)}</strong><small>Studio workspace</small></span>
            <a class="icon-button" href="./logout.php" aria-label="Log out">${icons.arrow}</a>
          </div>
        </div>
      </aside>
      <button type="button" class="nav-scrim${ui.navOpen ? " is-visible" : ""}" data-action="toggle-nav" aria-label="Close navigation"></button>
    `;
  }

  function saveButton() {
    const dirty = isDirty();
    const label = ui.saving ? "Saving…" : dirty ? "Save" : "Saved";
    return `
      <button type="button" class="button save-button" data-action="save" ${!dirty || ui.saving ? "disabled" : ""}>
        <span class="save-icon">${icons.check}</span><span>${label}</span>
      </button>
    `;
  }

  function renderTopbar() {
    let back = "";
    let actions = "";
    if (route.page === "pitch") {
      back = `<button type="button" class="icon-button mobile-back" data-route="c/${route.cId}" aria-label="Back to ${route.cId.toUpperCase()}">${icons.back}</button>`;
      actions = `<a class="button ghost-button" href="${escapeHtml(publicPitchUrl(draft))}" target="_blank" rel="noreferrer">Open page ${icons.external}</a>${saveButton()}`;
    } else if (route.page === "c") {
      actions = `<a class="button ghost-button" href="${escapeHtml(publicCUrl(route.cId))}" target="_blank" rel="noreferrer">Open page ${icons.external}</a>${saveButton()}`;
    } else if (route.page === "preview") {
      back = `<button type="button" class="icon-button mobile-back" data-route="previews" aria-label="Back to previews">${icons.back}</button>`;
      actions = `<button type="button" class="button ghost-button" data-action="copy-preview-link">${icons.copy} Copy link</button>${saveButton()}`;
    } else if (route.page === "frames") {
      const diskAction = ui.diskStatus?.connected
        ? `<button type="button" class="button primary-button" data-action="open-disk">${icons.disk} Browse Disk</button>`
        : `<a class="button primary-button" href="./auth/yandex-connect.php" target="_blank" rel="noopener">${icons.disk} Request code</a>`;
      actions = `<button type="button" class="button ghost-button gallery-upload-button" data-action="choose-upload" aria-label="${ui.uploadActive ? "Uploading images from Gallery" : "Upload images from Gallery"}" ${ui.uploadActive ? "disabled" : ""}>${icons.upload}<span>${ui.uploadActive ? "Uploading…" : "Gallery"}</span></button>${diskAction}`;
    } else if (route.page === "previews") {
      actions = `<button type="button" class="button primary-button" data-action="toggle-preview-form">${icons.add} New preview</button>`;
    }

    return `
      <header class="topbar">
        <div class="topbar-title">
          <button type="button" class="icon-button menu-button" data-action="toggle-nav" aria-label="Open navigation">${icons.menu}</button>
          ${back}
          <div><h1>${escapeHtml(currentTitle())}</h1></div>
        </div>
        <div class="topbar-actions">${actions}</div>
      </header>
    `;
  }

  function renderOverview() {
    const recentPreviews = [...state.previews]
      .sort((a, b) => String(b.createdAt || "").localeCompare(String(a.createdAt || "")))
      .slice(0, 3);
    const bank = bankShots();
    const assigned = bank.filter((shot) => pageUsage(shot.id).length > 0).length;
    const liveChannels = state.cProfiles.filter((profile) => profile.published).length;
    return `
      <section class="page overview-page">
        <header class="overview-hero studio-hero">
          <p class="eyebrow">LIREAUTOUR / WORKING INDEX</p>
          <h2>One desk for the image, the edit and the handoff.</h2>
          <p>Keep the library coherent, shape each public channel and deliver client work without leaving the studio system.</p>
        </header>

        <div class="quick-actions" aria-label="Quick actions">
          <button type="button" class="quick-action quick-action-primary" data-action="toggle-preview-form">
            <span class="quick-action-icon">${icons.previews}</span>
            <span><strong>Create a Preview</strong><small>Name + Yandex Disk link</small></span>
            ${icons.arrow}
          </button>
          <button type="button" class="quick-action" data-action="choose-upload" ${ui.uploadActive ? "disabled" : ""}>
            <span class="quick-action-icon">${icons.upload}</span>
            <span><strong>Add to Frames</strong><small>Curate once, publish anywhere</small></span>
            ${icons.arrow}
          </button>
        </div>

        <section class="overview-section">
          <div class="section-heading"><div><p class="eyebrow">AT A GLANCE</p><h2>Current material</h2></div></div>
          <div class="metric-line">
            <article><strong class="tabular">${bank.length}</strong><span>photos</span></article>
            <article><strong class="tabular">${assigned}</strong><span>in use</span></article>
            <article><strong class="tabular">${liveChannels}/5</strong><span>C-pages live</span></article>
            <article><strong class="tabular">${state.previews.length}</strong><span>previews</span></article>
          </div>
        </section>

        <section class="overview-section channel-index-section">
            <div class="section-heading"><div><p class="eyebrow">C1—C5</p><h2>C-pages</h2></div><small class="section-note">Five themed pages for the work.</small></div>
            <div class="channel-index">
              ${state.cProfiles.map((profile) => `
                <button type="button" class="channel-card${profile.id === "c5" ? " is-portrait" : ""}" data-route="c/${profile.id}">
                  <span class="channel-card-top"><strong>${profile.id.toUpperCase()}</strong><i class="${profile.published ? "is-live" : ""}">${profile.published ? "LIVE" : "DRAFT"}</i></span>
                  <span class="channel-card-copy"><b>${escapeHtml(profile.topic || C_TOPICS[profile.id])}</b><small>${escapeHtml(profile.description || C_DESCRIPTIONS[profile.id])}</small></span>
                  <span class="channel-card-foot"><em>${(profile.shotIds || []).length} photos</em>${icons.arrow}</span>
                </button>
              `).join("")}
            </div>
        </section>

        <div class="overview-columns">
          <section class="overview-section">
            <div class="section-heading"><div><p class="eyebrow">PREVIEWS</p><h2>Recent previews</h2></div><button type="button" class="text-button" data-route="previews">View all</button></div>
            <div class="flat-list">
              ${recentPreviews.length ? recentPreviews.map((preview) => renderPreviewRow(preview)).join("") : renderEmptyRow("No previews yet", "Create one with a client name and a Yandex Disk link.")}
            </div>
          </section>

          <section class="overview-section studio-note">
            <p class="eyebrow">WORKING PRINCIPLE</p>
            <blockquote>Every frame enters once. Every edit remains deliberate. Every client sees only what belongs to them.</blockquote>
          </section>
        </div>
      </section>
      ${ui.previewFormOpen ? renderPreviewCreateModal() : ""}
    `;
  }

  function renderEmptyRow(title, copy) {
    return `<div class="empty-row"><strong>${escapeHtml(title)}</strong><span>${escapeHtml(copy)}</span></div>`;
  }

  function renderUploadProgress() {
    if (!ui.uploadActive) return "";
    const position = ui.uploadTotal > 1 ? ` · ${ui.uploadCurrent} of ${ui.uploadTotal}` : "";
    const stage = ui.uploadStage || "Uploading image";
    return `
      <div class="upload-progress" role="status" aria-live="polite">
        <span style="width:${Math.max(0, Math.min(100, ui.uploadProgress))}%"></span>
        <p><strong>${escapeHtml(stage)}${position}</strong><b class="tabular">${ui.uploadProgress}%</b></p>
      </div>
    `;
  }

  function renderFrames() {
    const query = normalizeText(ui.frameFilter);
    const availableShots = bankShots();
    const filtered = availableShots.filter((shot) => {
      const haystack = normalizeText(`${shot.filename || ""} ${shotClientName(shot)} ${pageUsage(shot.id).join(" ")}`);
      return !query || haystack.includes(query);
    });

    return `
      <section class="page frames-page">
        ${renderDiskPanel()}
        ${renderUploadProgress()}
        <header class="page-intro photo-bank-tools">
          <label class="search-field"><span class="sr-only">Search photos</span><input type="search" value="${escapeHtml(ui.frameFilter)}" placeholder="Search filename, client or usage" data-filter="frames" /></label>
        </header>

        ${filtered.length ? `
          <div class="photo-grid" aria-label="Frames">
            ${filtered.map((shot) => renderBankShot(shot)).join("")}
          </div>
        ` : `<div class="large-empty"><span>${icons.frames}</span><h3>${availableShots.length ? "Nothing matches" : "Frames is empty"}</h3><p>${availableShots.length ? "Try a shorter search." : "Add finished images from Gallery or Disk."}</p><div class="large-empty-actions"><button type="button" class="button primary-button" data-action="choose-upload" ${ui.uploadActive ? "disabled" : ""}>${icons.upload} Gallery</button><button type="button" class="button ghost-button" data-action="open-disk">${icons.disk} Browse Disk</button></div></div>`}
      </section>
      ${renderDiskBrowser()}
    `;
  }

  function renderDiskPanel() {
    const disk = ui.diskStatus;
    const storage = disk?.storage;
    const storageLabel = storage?.measuredAt && storage?.limitBytes
      ? `${formatBytes(storage.usedBytes)} used of ${formatQuota(storage.limitBytes)}${storage.stale ? " · update delayed" : ""}`
      : storage?.limitBytes
        ? "Account usage unavailable"
        : "";
    const storageTitle = storage?.measuredAt ? `Measured ${storage.measuredAt}` : "";
    const status = ui.diskLoading && !disk
      ? "Checking Disk…"
      : !disk?.configured
        ? "Setup incomplete"
        : !disk?.connected
          ? "Not connected"
          : "Connected";
    return `
      <section class="photo-bank-panel" aria-label="Frames controls">
        <div class="disk-account">
          <div class="disk-summary">
            <div class="disk-summary-title"><span class="disk-mark">${icons.disk}</span><div><strong>Yandex Disk</strong><small data-disk-connection class="${disk?.connected ? "is-ready" : ""}">${escapeHtml(status)}</small></div></div>
            <div class="disk-summary-meta">
              ${storageLabel ? `<span title="${escapeHtml(storageTitle)}">${escapeHtml(storageLabel)}</span>` : ""}
              ${disk?.connected ? `<button type="button" class="text-button" data-action="open-disk">Browse</button>` : ""}
            </div>
          </div>
          ${disk?.configured && !disk?.connected ? `
            <form class="disk-code-form" data-form="connect-yandex-code">
              <a class="button ghost-button" href="./auth/yandex-connect.php" target="_blank" rel="noopener">Request code</a>
              <label><span class="sr-only">Yandex 16-character code</span><input name="code" data-yandex-code inputmode="text" autocomplete="off" autocapitalize="none" spellcheck="false" pattern="[A-Za-z0-9_-]{16}" minlength="16" maxlength="16" placeholder="16-character code" required /></label>
              <button class="button primary-button" type="submit" ${ui.diskConnecting ? "disabled" : ""}>${ui.diskConnecting ? "Connecting…" : "Connect"}</button>
            </form>
          ` : ""}
          <div data-disk-jobs>${renderDiskJobs(disk)}</div>
          ${ui.diskError && !ui.diskBrowserOpen ? `<p class="disk-error">${escapeHtml(ui.diskError)}</p>` : ""}
        </div>
        <div class="photo-clients">
          <strong>Clients</strong>
          <form class="inline-create compact-client-form" data-form="add-client">
            <label><span class="sr-only">Client name</span><input name="name" placeholder="Add client" autocomplete="off" required /></label>
            <button class="button ghost-button" type="submit">${icons.add}<span class="sr-only">Add client</span></button>
          </form>
          <div class="client-chip-list" aria-label="Clients list">
            ${state.clients.length ? state.clients.map((client) => `<span>${escapeHtml(client.name)}<button type="button" data-action="delete-client" data-id="${escapeHtml(client.id)}" aria-label="Remove ${escapeHtml(client.name)}">${icons.close}</button></span>`).join("") : `<small>No clients</small>`}
          </div>
        </div>
      </section>
    `;
  }

  function renderDiskJobs(disk) {
    const jobs = Array.isArray(disk?.jobs)
      ? disk.jobs
        .filter((job) => !["Ready"].includes(job.status))
        .sort((a, b) => Number(b.status === "Error") - Number(a.status === "Error"))
        .slice(0, 5)
      : [];
    if (!jobs.length) return "";
    return `<div class="disk-jobs">${jobs.map((job) => {
      const origin = job.sourceType === "gallery" ? "Gallery" : "Disk";
      return `<p${job.error ? ` class="has-error"` : ""}><span><i>${origin}</i><em>${escapeHtml(job.name || "Image")}</em>${job.error ? `<small>${escapeHtml(job.error)}</small>` : ""}</span><b>${escapeHtml(job.status || "Queued")}</b></p>`;
    }).join("")}</div>`;
  }

  function sortedDiskEntries(listing) {
    const query = normalizeText(ui.diskFilter);
    const entries = [...(listing?.entries || [])].filter((entry) => !query || normalizeText(entry.name).includes(query));
    const [field, direction] = ui.diskSort.split("-");
    const multiplier = direction === "asc" ? 1 : -1;
    entries.sort((a, b) => {
      if (field === "name") {
        return String(a.name || "").localeCompare(String(b.name || ""), undefined, { numeric: true, sensitivity: "base" }) * multiplier;
      }
      const aTime = Date.parse(a[field] || "") || 0;
      const bTime = Date.parse(b[field] || "") || 0;
      if (aTime !== bTime) return (aTime - bTime) * multiplier;
      return String(a.name || "").localeCompare(String(b.name || ""), undefined, { numeric: true, sensitivity: "base" });
    });
    return entries;
  }

  function renderDiskBrowser() {
    if (!ui.diskBrowserOpen) return "";
    const listing = ui.diskListing;
    const entries = sortedDiskEntries(listing);
    const allEntryCount = (listing?.entries || []).length;
    const path = listing?.path || "disk:/";
    const parent = path.replace(/\/?[^/]+$/, "") || "disk:/";
    return `
      <div class="modal-layer" role="dialog" aria-modal="true" aria-label="Yandex Disk">
        <button type="button" class="modal-backdrop" data-action="close-disk" aria-label="Close Disk browser"></button>
        <section class="modal-card disk-browser">
          <header class="modal-head">
            <div><p class="eyebrow">Yandex Disk</p><h2>${escapeHtml(listing?.name || "Disk")}</h2></div>
            <button type="button" class="icon-button modal-close" data-action="close-disk" aria-label="Close">${icons.close}</button>
          </header>
          <div class="disk-browser-path">
            ${path !== "disk:/" ? `<button type="button" class="text-button" data-action="disk-open-folder" data-path="${escapeHtml(parent)}">${icons.back} Back</button>` : ""}
            <span>${escapeHtml(path.replace(/^disk:\/?/, "Disk / ") || "Disk")}</span>
            <small>${allEntryCount ? `${entries.length} of ${allEntryCount}` : ""}</small>
          </div>
          <div class="disk-browser-tools">
            <label class="search-field"><span class="sr-only">Search by name</span><input type="search" value="${escapeHtml(ui.diskFilter)}" placeholder="Search by name" data-filter="disk" autocomplete="off" /></label>
            <label class="compact-select"><span class="sr-only">Sort Disk items</span><select data-disk-sort>
              <option value="name-asc"${ui.diskSort === "name-asc" ? " selected" : ""}>Alphabet · A–Z</option>
              <option value="name-desc"${ui.diskSort === "name-desc" ? " selected" : ""}>Alphabet · Z–A</option>
              <option value="created-desc"${ui.diskSort === "created-desc" ? " selected" : ""}>Date added · newest</option>
              <option value="created-asc"${ui.diskSort === "created-asc" ? " selected" : ""}>Date added · oldest</option>
              <option value="modified-desc"${ui.diskSort === "modified-desc" ? " selected" : ""}>Edited · newest</option>
              <option value="modified-asc"${ui.diskSort === "modified-asc" ? " selected" : ""}>Edited · oldest</option>
            </select></label>
          </div>
          ${ui.diskError ? `<p class="disk-error disk-browser-error">${escapeHtml(ui.diskError)}</p>` : ""}
          ${ui.diskLoading ? `<div class="disk-loading">Loading…</div>` : `
            <div class="disk-grid">
              ${entries.length ? entries.map((entry) => {
                const selected = entry.type === "dir" ? ui.diskFolders.has(entry.path) : ui.diskSelection.has(entry.path);
                return `<article class="disk-entry${selected ? " is-selected" : ""}">
                  ${entry.type === "file" ? `<span class="disk-thumb"><img src="${escapeHtml(entry.thumbnailUrl)}" alt="" loading="lazy" decoding="async" data-disk-thumbnail /><i>${icons.frames}</i></span>` : `<span class="disk-folder">${icons.frames}</span>`}
                  <div><strong title="${escapeHtml(entry.name)}">${escapeHtml(entry.name)}</strong><small>${entry.type === "dir" ? "Folder" : `${formatBytes(entry.size)} · edited ${dateLabel(entry.modified, "unknown")}`}</small></div>
                  ${entry.type === "dir" ? `<div class="disk-entry-actions"><button type="button" class="icon-button" data-action="disk-open-folder" data-path="${escapeHtml(entry.path)}" aria-label="Open ${escapeHtml(entry.name)}">${icons.arrow}</button><button type="button" class="icon-button" data-action="disk-toggle-folder" data-path="${escapeHtml(entry.path)}" aria-label="${selected ? "Remove" : "Import"} ${escapeHtml(entry.name)} recursively">${selected ? icons.check : icons.add}</button></div>` : `<button type="button" class="disk-select" data-action="disk-toggle-file" data-path="${escapeHtml(entry.path)}" aria-label="${selected ? "Remove" : "Select"} ${escapeHtml(entry.name)}">${selected ? icons.check : icons.add}</button>`}
                </article>`;
              }).join("") : `<div class="large-empty"><h3>${allEntryCount ? "No names match" : "No supported images or folders here"}</h3>${allEntryCount ? "<p>Try a shorter search.</p>" : ""}</div>`}
            </div>
          `}
          <footer class="modal-foot disk-browser-foot">
            <div><span>${diskSelectedCount()} selected</span><label class="compact-select"><span class="sr-only">Client</span><select data-disk-client><option value="">No client</option>${state.clients.map((client) => `<option value="${escapeHtml(client.id)}"${client.id === ui.diskClientId ? " selected" : ""}>${escapeHtml(client.name)}</option>`).join("")}</select></label></div>
            <button type="button" class="button primary-button" data-action="disk-import" ${!diskSelectedCount() || ui.diskImporting ? "disabled" : ""}>${ui.diskImporting ? "Queueing…" : "Import"}</button>
          </footer>
        </section>
      </div>
    `;
  }

  function renderBankShot(shot) {
    const usage = pageUsage(shot.id);
    return `
      <article class="bank-shot">
        <div class="bank-image-wrap">
          <img src="${escapeHtml(shot.thumbUrl || shot.imageUrl || "")}" alt="" loading="lazy" decoding="async" />
          <button type="button" class="icon-button image-delete" data-action="delete-shot" data-id="${escapeHtml(shot.id)}" aria-label="Delete ${escapeHtml(shot.filename || "photo")}">${icons.close}</button>
        </div>
        <div class="bank-shot-copy">
          <strong title="${escapeHtml(shot.filename || "Photo")}">${escapeHtml(shot.filename || "Photo")}</strong>
          <small>${shot.width && shot.height ? `${shot.width} × ${shot.height}` : "Finished frame"}</small>
          <label class="compact-select"><span class="sr-only">Client</span><select data-shot-client="${escapeHtml(shot.id)}"><option value="">No client</option>${state.clients.map((client) => `<option value="${escapeHtml(client.id)}"${client.id === shot.clientId ? " selected" : ""}>${escapeHtml(client.name)}</option>`).join("")}</select></label>
          <div class="usage-line">${usage.length ? usage.slice(0, 3).map((item) => `<span>${escapeHtml(item)}</span>`).join("") : "<span>Not in use</span>"}${usage.length > 3 ? `<span>+${usage.length - 3}</span>` : ""}</div>
        </div>
      </article>
    `;
  }

  function renderClients() {
    return `
      <section class="page clients-page">
        <header class="page-intro compact-intro">
          <form class="inline-create" data-form="add-client">
            <label><span class="sr-only">Client name</span><input name="name" placeholder="New client name" autocomplete="off" required /></label>
            <button class="button primary-button" type="submit">${icons.add} Add client</button>
          </form>
        </header>

        <div class="client-table" role="table" aria-label="Clients">
          <div class="table-head" role="row"><span>Client</span><span>Photos</span><span>Surfaces</span><span></span></div>
          ${state.clients.length ? state.clients.map((client) => {
            const shots = state.shots.filter((shot) => shot.clientId === client.id);
            const surfaces = new Set(shots.flatMap((shot) => pageUsage(shot.id)));
            return `
              <div class="client-row" role="row">
                <strong>${escapeHtml(client.name)}</strong>
                <span class="tabular">${shots.length}</span>
                <span class="tabular">${surfaces.size}</span>
                <div class="row-actions"><button type="button" class="icon-button danger-icon" data-action="delete-client" data-id="${escapeHtml(client.id)}" aria-label="Delete ${escapeHtml(client.name)}">${icons.close}</button></div>
              </div>
            `;
          }).join("") : `<div class="empty-row"><strong>No clients yet</strong><span>Add the first name above.</span></div>`}
        </div>
      </section>
      ${ui.previewFormOpen ? renderPreviewCreateModal() : ""}
    `;
  }

  function renderCEditor() {
    if (!draft) return `<section class="page"><div class="large-empty"><h3>Collection not found</h3></div></section>`;
    const isPitch = route.page === "pitch";

    return `
      <section class="page editor-page">
        <div class="editor-grid">
          <div class="editor-main">
            <section class="editor-section statement-section">
              <div class="section-heading"><div><p class="eyebrow">C-PAGE COPY</p><h2>Page description</h2></div></div>
              <div class="field-grid">
                <label class="field field-wide"><span>What belongs here</span><textarea rows="4" data-draft-field="description" placeholder="Describe the point of view behind this C-page.">${escapeHtml(draft.description || "")}</textarea></label>
              </div>
            </section>

            <section class="editor-section sequence-section">
              <div class="section-heading">
                <div><p class="eyebrow">PUBLIC ORDER</p><h2>Photos <span class="tabular">${(draft.shotIds || []).length}</span></h2></div>
                <div class="section-heading-actions">
                  ${!isPitch ? `<button type="button" class="button ghost-button" data-action="randomize-c-page"${(draft.shotIds || []).length < 2 ? " disabled" : ""}>${icons.sync} Randomize</button>` : ""}
                  <button type="button" class="button ghost-button" data-action="open-picker">${icons.add} Add from Frames</button>
                </div>
              </div>
              ${renderSequence(draft.shotIds || [])}
            </section>
          </div>

          <aside class="editor-aside">
            ${renderPageMiniature(draft, isPitch)}
            <section class="aside-block">
              <h3>Publication</h3>
              <label class="switch-row"><span><strong>Page available</strong></span><input type="checkbox" data-draft-field="published"${draft.published ? " checked" : ""} /><i></i></label>
              ${isPitch ? `
                <label class="switch-row"><span><strong>Link to ${route.cId.toUpperCase()}</strong></span><input type="checkbox" data-draft-field="allowCRootLink"${draft.allowCRootLink ? " checked" : ""} /><i></i></label>
                <label class="switch-row"><span><strong>Link to LIREAUTOUR</strong></span><input type="checkbox" data-draft-field="allowLireautourRootLink"${draft.allowLireautourRootLink ? " checked" : ""} /><i></i></label>
              ` : ""}
            </section>
            <section class="aside-block link-block">
              <h3>Public link</h3>
              <p>${escapeHtml(isPitch ? publicPitchUrl(draft) : publicCUrl(route.cId))}</p>
              <button type="button" class="text-button" data-action="copy-page-link">${icons.copy} Copy address</button>
            </section>
            ${isPitch ? `<section class="aside-block danger-block"><p>Deleting this page keeps every photo in Frames.</p><button type="button" class="text-button danger-text" data-action="delete-pitch">Delete page</button></section>` : ""}
          </aside>
        </div>
      </section>
    `;
  }

  function renderSequence(ids, { allowAdd = true } = {}) {
    const shots = shotMap();
    if (!ids.length) {
      if (!allowAdd) {
        return `<div class="sequence-empty is-static"><span>${icons.sync}</span><strong>No imported photos yet</strong><small>Sync the connected Yandex Disk folder to populate this preview.</small></div>`;
      }
      return `<button type="button" class="sequence-empty" data-action="open-picker"><span>${icons.add}</span><strong>Add photos</strong><small>Choose photos from Frames.</small></button>`;
    }
    return `
      <div class="sequence-grid">
        ${ids.map((id, index) => {
          const shot = shots.get(id);
          if (!shot) return "";
          return `
            <article class="sequence-shot" draggable="true" data-shot-id="${escapeHtml(id)}">
              <div class="sequence-index tabular">${String(index + 1).padStart(2, "0")}</div>
              <img src="${escapeHtml(shot.thumbUrl || shot.imageUrl || "")}" alt="" loading="lazy" decoding="async" />
              <div class="sequence-meta"><strong>${escapeHtml(shotClientName(shot))}</strong><small>${escapeHtml(shot.filename || "Photo")}</small></div>
              <div class="sequence-actions">
                <button type="button" class="icon-button" data-action="move-shot" data-id="${escapeHtml(id)}" data-direction="-1" aria-label="Move photo up"${index === 0 ? " disabled" : ""}>${icons.chevronUp}</button>
                <button type="button" class="icon-button" data-action="move-shot" data-id="${escapeHtml(id)}" data-direction="1" aria-label="Move photo down"${index === ids.length - 1 ? " disabled" : ""}>${icons.chevronDown}</button>
                <button type="button" class="icon-button danger-icon" data-action="remove-sequence-shot" data-id="${escapeHtml(id)}" aria-label="Remove photo from page">${icons.remove}</button>
              </div>
            </article>
          `;
        }).join("")}
      </div>
    `;
  }

  function renderPageMiniature(entity, isPitch) {
    const shots = shotMap();
    const sample = (entity.shotIds || []).slice(0, 3).map((id) => shots.get(id)).filter(Boolean);
    return `
      <figure class="page-miniature">
        <div class="miniature-head"><strong>${route.cId.toUpperCase()}</strong><span>${escapeHtml(C_TOPICS[route.cId])}</span></div>
        <p>${escapeHtml(entity.description || "Collection description")}</p>
        <div class="miniature-stream">${sample.length ? sample.map((shot) => `<img src="${escapeHtml(shot.thumbUrl || shot.imageUrl || "")}" alt="" />`).join("") : `<div class="miniature-placeholder"></div><div class="miniature-placeholder"></div>`}</div>
        <figcaption>${isPitch ? "Private C-page pattern" : "Public C-page pattern"}</figcaption>
      </figure>
    `;
  }

  function renderPreviews() {
    const sorted = [...state.previews].sort((a, b) => String(b.createdAt || "").localeCompare(String(a.createdAt || "")));
    return `
      <section class="page previews-page">
        ${ui.previewFormOpen ? renderInlinePreviewForm() : ""}
        <div class="preview-list">
          ${sorted.length ? sorted.map((preview) => renderPreviewCard(preview)).join("") : `<div class="large-empty"><span>${icons.previews}</span><h3>No Previews yet</h3><p>Client name and Yandex Disk link are all you need.</p><button type="button" class="button primary-button" data-action="toggle-preview-form">${icons.add} New Preview</button></div>`}
        </div>
      </section>
    `;
  }

  function renderInlinePreviewForm(prefill = "") {
    return `
      <form class="preview-create" data-form="create-preview">
        <div><h2>Create Preview</h2></div>
        <label class="field"><span>Client name</span><input name="clientName" value="${escapeHtml(prefill)}" placeholder="Sminex" autocomplete="organization" required /></label>
        <label class="field"><span>Public Yandex Disk folder</span><input type="url" name="sourceUrl" placeholder="https://disk.yandex.ru/d/..." inputmode="url" required /></label>
        ${renderPreviewProgress()}
        <div class="form-actions"><button type="button" class="button ghost-button" data-action="toggle-preview-form"${ui.previewCreating ? " disabled" : ""}>Cancel</button><button type="submit" class="button primary-button"${ui.previewCreating ? " disabled" : ""}>Create Preview ${icons.arrow}</button></div>
      </form>
    `;
  }

  function renderPreviewProgress() {
    return `<div class="preview-create-status${ui.previewStage ? " is-visible" : ""}" data-tone="${escapeHtml(ui.previewStageTone)}" role="status" aria-live="polite"><i></i><span>${escapeHtml(ui.previewStage)}</span></div>`;
  }

  function setPreviewProgress(message, tone = "") {
    ui.previewStage = message;
    ui.previewStageTone = tone;
    app.querySelectorAll(".preview-create-status").forEach((node) => {
      node.classList.toggle("is-visible", Boolean(message));
      node.dataset.tone = tone;
      const label = node.querySelector("span");
      if (label) label.textContent = message;
    });
  }

  function renderPreviewCreateModal() {
    return `
      <div class="modal-layer" role="presentation">
        <button type="button" class="modal-backdrop" data-action="toggle-preview-form" aria-label="Close Preview form"></button>
        <div class="modal-card compact-modal" role="dialog" aria-modal="true" aria-labelledby="preview-create-title">
          <button type="button" class="icon-button modal-close" data-action="toggle-preview-form" aria-label="Close">${icons.close}</button>
          <form class="preview-create modal-form" data-form="create-preview">
            <div><h2 id="preview-create-title">Create Preview</h2></div>
            <label class="field"><span>Client name</span><input name="clientName" placeholder="Sminex" autocomplete="organization" required autofocus /></label>
            <label class="field"><span>Public Yandex Disk folder</span><input type="url" name="sourceUrl" placeholder="https://disk.yandex.ru/d/..." inputmode="url" required /></label>
            ${renderPreviewProgress()}
            <div class="form-actions"><button type="button" class="button ghost-button" data-action="toggle-preview-form"${ui.previewCreating ? " disabled" : ""}>Cancel</button><button type="submit" class="button primary-button"${ui.previewCreating ? " disabled" : ""}>Create Preview ${icons.arrow}</button></div>
          </form>
        </div>
      </div>
    `;
  }

  function renderPreviewRow(preview) {
    return `
      <button type="button" class="flat-row" data-route="preview/${encodeURIComponent(preview.id)}">
        <span class="preview-avatar">${escapeHtml(preview.clientName.slice(0, 1).toUpperCase())}</span>
        <span><b>${escapeHtml(preview.clientName)}</b><small>${(preview.shotIds || []).length} photos · ${dateLabel(preview.expiresAt)}</small></span>
        ${icons.arrow}
      </button>
    `;
  }

  function renderPreviewCard(preview) {
    const shots = shotMap();
    const cover = shots.get((preview.shotIds || [])[0]);
    const revoked = preview.revoked || !preview.published;
    return `
      <article class="preview-card">
        <button type="button" class="preview-cover" data-route="preview/${encodeURIComponent(preview.id)}">
          ${cover ? `<img src="${escapeHtml(cover.thumbUrl || cover.imageUrl || "")}" alt="" loading="lazy" />` : `<span class="preview-cover-empty">${icons.lock}</span>`}
        </button>
        <div class="preview-card-copy">
          <div><p class="eyebrow">${revoked ? "ACCESS CLOSED" : "CLIENT PREVIEW"}</p><h3>${escapeHtml(preview.clientName)}</h3></div>
          <dl><div><dt>Photos</dt><dd class="tabular">${(preview.shotIds || []).length}</dd></div><div><dt>Comments</dt><dd class="tabular">${(preview.comments || []).length}</dd></div><div><dt>Expires</dt><dd>${dateLabel(preview.expiresAt)}</dd></div><div><dt>Updated</dt><dd>${dateLabel(preview.updatedAt || preview.createdAt, "—")}</dd></div></dl>
          <button type="button" class="button ghost-button" data-route="preview/${encodeURIComponent(preview.id)}">Manage ${icons.arrow}</button>
        </div>
      </article>
    `;
  }

  function renderPreviewEditor() {
    if (!draft) return `<section class="page"><div class="large-empty"><h3>Preview not found</h3></div></section>`;
    const link = publicPreviewUrl(draft);
    const sourceHost = draft.sourceConfigured ? "Yandex Disk · source connected" : "Yandex Disk";
    return `
      <section class="page editor-page preview-editor">
        <div class="preview-editor-hero">
          <div><h2>${escapeHtml(draft.clientName)}</h2><p>${(draft.shotIds || []).length} photos · ${dateLabel(draft.expiresAt)}</p></div>
              <div class="preview-link-box"><span>${icons.lock}</span><p>${escapeHtml(link)}</p><button type="button" class="icon-button" data-action="copy-preview-link" aria-label="Copy Preview link">${icons.copy}</button></div>
        </div>

        <div class="editor-grid">
          <div class="editor-main">
            <section class="editor-section">
              <div class="section-heading"><div><h2>Source</h2></div><button type="button" class="button ghost-button" data-action="sync-preview">${icons.sync} Sync</button></div>
              <div class="source-row"><span class="source-mark">Я</span><span><strong>${escapeHtml(sourceHost)}</strong><small>${draft.syncError ? escapeHtml(draft.syncError) : draft.lastSyncedAt ? `Last synced ${dateLabel(draft.lastSyncedAt)}` : "Ready to import"}</small></span><span class="tabular">${(draft.shotIds || []).length} files</span></div>
            </section>

            <section class="editor-section sequence-section">
              <div class="section-heading"><div><h2>Photos <span class="tabular">${(draft.shotIds || []).length}</span></h2></div></div>
              ${renderSequence(draft.shotIds || [], { allowAdd: false })}
            </section>

            <section class="editor-section preview-comments-section">
              <div class="section-heading"><div><h2>Client comments <span class="tabular">${(draft.comments || []).length}</span></h2></div></div>
              ${renderPreviewComments(draft)}
            </section>
          </div>

          <aside class="editor-aside">
            <section class="aside-block">
              <h3>Details</h3>
              <label class="field"><span>Client name</span><input value="${escapeHtml(draft.clientName)}" data-draft-field="clientName" /></label>
              <label class="field"><span>Expires</span><input type="date" value="${escapeHtml(isoDate(draft.expiresAt))}" data-draft-field="expiresAt" /></label>
            </section>
            <section class="aside-block">
              <h3>Protection</h3>
              <label class="switch-row"><span><strong>Preview available</strong></span><input type="checkbox" data-draft-field="published"${draft.published ? " checked" : ""} /><i></i></label>
              <label class="switch-row"><span><strong>Photo watermarks</strong><small>Show LIREAUTOURDUMONDE on every photo</small></span><input type="checkbox" data-draft-field="showWatermark"${draft.showWatermark !== false ? " checked" : ""} /><i></i></label>
              <div class="fixed-protection-row"><span>${icons.lock}</span><span><strong>Downloads blocked</strong></span></div>
            </section>
            <section class="aside-block danger-block"><h3>Access</h3>${draft.revoked ? `<p>Revoked</p>` : `<button type="button" class="text-button danger-text" data-action="revoke-preview">Revoke Preview</button>`}<button type="button" class="text-button danger-text" data-action="delete-preview">Delete Preview</button></section>
          </aside>
        </div>
      </section>
    `;
  }

  function renderPreviewComments(preview) {
    const shots = shotMap();
    const order = new Map((preview.shotIds || []).map((id, index) => [id, index]));
    const comments = [...(preview.comments || [])]
      .filter((comment) => String(comment.text || "").trim())
      .sort((a, b) => (order.get(a.shotId) ?? Number.MAX_SAFE_INTEGER) - (order.get(b.shotId) ?? Number.MAX_SAFE_INTEGER));
    if (!comments.length) {
      return `<div class="comments-empty"><span>${icons.previews}</span><strong>No client comments yet</strong><small>Notes saved below individual photos will appear here.</small></div>`;
    }
    return `<div class="preview-comments">${comments.map((comment) => {
      const shot = shots.get(comment.shotId);
      return `<article class="preview-comment">
        ${shot ? `<img src="${escapeHtml(shot.thumbUrl || shot.imageUrl || "")}" alt="" loading="lazy" decoding="async" />` : `<span class="preview-comment-missing">${icons.frames}</span>`}
        <div><p>${escapeHtml(comment.text)}</p><small>${escapeHtml(shot?.filename || "Photo no longer in Preview")} · ${dateLabel(comment.updatedAt || comment.createdAt, "Saved")}</small></div>
      </article>`;
    }).join("")}</div>`;
  }

  function renderSettings() {
    const passkeys = Array.isArray(state.passkeys?.items) ? state.passkeys.items : [];
    const registrationOpen = Boolean(state.passkeys?.registrationOpen || state.session?.passkeyRegistrationOpen);
    return `
      <section class="page settings-page">
        <div class="settings-grid">
          <section class="settings-section">
            <div class="section-heading"><div><h2>Passkeys</h2></div><span class="count-badge tabular">${passkeys.length}</span></div>
            ${passkeys.length < 2 ? `<div class="security-warning"><span>${icons.lock}</span><p><strong>Add a second passkey.</strong> A backup device prevents an avoidable lockout.</p></div>` : ""}
            <div class="passkey-list">
              ${passkeys.length ? passkeys.map((passkey) => `
                <article class="passkey-row">
                  <span class="passkey-icon">${icons.lock}</span>
                  <span><strong>${escapeHtml(passkey.deviceLabel || "Passkey")}</strong><small>Added ${dateLabel(passkey.createdAt, "—")}${passkey.lastUsedAt ? ` · used ${dateLabel(passkey.lastUsedAt)}` : ""}</small></span>
                  <button type="button" class="text-button danger-text" data-action="revoke-passkey" data-id="${escapeHtml(passkey.id)}"${!state.passkeys?.canRevoke || passkeys.length <= 1 ? " disabled" : ""}>Revoke</button>
                </article>
              `).join("") : renderEmptyRow("No passkeys reported", "The server may not expose passkey metadata yet.")}
            </div>
          </section>

          <section class="settings-section">
            <div class="section-heading"><div><h2>Add passkey</h2></div></div>
            ${registrationOpen ? `
              <form class="passkey-form" data-passkey-register>
                <label class="field"><span>Display name</span><input name="displayName" value="LIREAUTOUR Admin" autocomplete="name" /></label>
                <label class="field"><span>Device label</span><input name="deviceLabel" placeholder="Personal iPhone" autocomplete="off" required /></label>
                <button type="submit" class="button primary-button">Register with Face ID / Touch ID</button>
                <div class="auth-inline-status" data-auth-status></div>
              </form>
            ` : `<div class="registration-closed"><span>${icons.lock}</span><h4>Registration window is closed</h4><p>Open it briefly in the server configuration when adding a trusted device, then close it again.</p></div>`}
          </section>

          <section class="settings-section settings-links">
            <div><h2>Recovery</h2></div>
            <a class="button ghost-button" href="./auth/recovery-codes.php">Manage recovery codes ${icons.arrow}</a>
          </section>
        </div>
      </section>
    `;
  }

  function renderFramePicker() {
    if (!ui.pickerOpen || !draft) return "";
    const selectedInDraft = new Set(draft.shotIds || []);
    const query = normalizeText(ui.pickerFilter);
    const filtered = bankShots().filter((shot) => {
      const haystack = normalizeText(`${shot.filename || ""} ${shotClientName(shot)}`);
      return !query || haystack.includes(query);
    });
    return `
      <div class="modal-layer" role="presentation">
        <button type="button" class="modal-backdrop" data-action="close-picker" aria-label="Close photo picker"></button>
        <section class="modal-card picker-modal" role="dialog" aria-modal="true" aria-labelledby="picker-title">
          <header class="modal-head"><div><h2 id="picker-title">Choose photos</h2></div><button type="button" class="icon-button modal-close" data-action="close-picker" aria-label="Close">${icons.close}</button></header>
          <label class="search-field"><span class="sr-only">Search photos</span><input type="search" value="${escapeHtml(ui.pickerFilter)}" placeholder="Search filename or client" data-filter="picker" autofocus /></label>
          <div class="picker-grid">
            ${filtered.length ? filtered.map((shot) => {
              const checked = selectedInDraft.has(shot.id) || ui.pickerSelection.has(shot.id);
              return `
                <button type="button" class="picker-shot${checked ? " is-selected" : ""}" data-action="toggle-picker-shot" data-id="${escapeHtml(shot.id)}"${selectedInDraft.has(shot.id) ? " disabled" : ""}>
                  <img src="${escapeHtml(shot.thumbUrl || shot.imageUrl || "")}" alt="" loading="lazy" />
                  <span class="picker-check">${icons.check}</span>
                  <span><strong>${escapeHtml(shotClientName(shot))}</strong><small>${escapeHtml(shot.filename || "Photo")}</small></span>
                </button>
              `;
            }).join("") : `<div class="empty-row"><strong>No photos found</strong><span>Try another search.</span></div>`}
          </div>
          <footer class="modal-foot"><span><b class="tabular">${ui.pickerSelection.size}</b> selected</span><div><button type="button" class="button ghost-button" data-action="close-picker">Cancel</button><button type="button" class="button primary-button" data-action="apply-picker"${!ui.pickerSelection.size ? " disabled" : ""}>Add photos</button></div></footer>
        </section>
      </div>
    `;
  }

  function renderPage() {
    if (route.page === "overview") return renderOverview();
    if (route.page === "frames") return renderFrames();
    if (route.page === "clients") return renderClients();
    if (route.page === "c" || route.page === "pitch") return renderCEditor();
    if (route.page === "previews") return renderPreviews();
    if (route.page === "preview") return renderPreviewEditor();
    if (route.page === "settings") return renderSettings();
    return renderOverview();
  }

  function renderToast() {
    if (!ui.toast) return "";
    return `<div class="toast" data-tone="${escapeHtml(ui.toast.tone || "")}" role="status"><span>${ui.toast.tone === "error" ? icons.close : icons.check}</span><p>${escapeHtml(ui.toast.message)}</p></div>`;
  }

  function render() {
    if (loading) {
      app.innerHTML = `<div class="boot"><div class="boot-mark"><strong>LIREAUTOURDUMONDE</strong><span>commercial photography project</span></div><i></i></div>`;
      return;
    }
    app.innerHTML = `
      <div class="admin-shell">
        ${renderSidebar()}
        <div class="workspace">
          ${renderTopbar()}
          <main class="workspace-main">${renderPage()}</main>
        </div>
        ${renderFramePicker()}
        ${renderToast()}
      </div>
    `;
    document.title = `${currentTitle()} — LIREAUTOUR Admin`;
    resizeTextareas();
    if (route.page === "frames" && !ui.diskStatus && !ui.diskLoading) {
      void loadDiskStatus({ silent: true });
    }
    scheduleImportPoll();
  }

  function renderPreservingPickerScroll() {
    const positions = new Map();
    [".disk-browser", ".disk-grid", ".picker-modal", ".picker-grid"].forEach((selector) => {
      const element = app.querySelector(selector);
      if (element) positions.set(selector, element.scrollTop);
    });
    render();
    positions.forEach((scrollTop, selector) => {
      const element = app.querySelector(selector);
      if (element) element.scrollTop = scrollTop;
    });
  }

  function resizeTextareas() {
    app.querySelectorAll("textarea").forEach((textarea) => {
      textarea.style.height = "auto";
      textarea.style.height = `${Math.max(textarea.scrollHeight, 112)}px`;
    });
  }

  function syncSaveButton() {
    const button = app.querySelector('[data-action="save"]');
    if (!button) return;
    const dirty = isDirty();
    button.disabled = !dirty || ui.saving;
    const label = button.querySelector("span:last-child");
    if (label) label.textContent = ui.saving ? "Saving…" : dirty ? "Save" : "Saved";
  }

  function showToast(message, tone = "success", duration = 2800) {
    window.clearTimeout(toastTimer);
    ui.toast = { message, tone };
    render();
    toastTimer = window.setTimeout(() => {
      ui.toast = null;
      render();
    }, duration);
  }

  function go(next) {
    const nextRoute = typeof next === "string" ? parseRoute(`#${next}`) : next;
    if (isDirty() && !window.confirm("Leave without saving your changes?")) return;
    ui.navOpen = false;
    const hash = routeHash(nextRoute);
    if (window.location.hash === hash) {
      route = nextRoute;
      hydrateDraft();
      render();
      return;
    }
    window.location.hash = hash;
  }

  function updateStateEntity(collection, entity) {
    const index = state[collection].findIndex((item) => item.id === entity.id);
    if (index >= 0) state[collection][index] = { ...state[collection][index], ...entity };
    else state[collection].unshift(entity);
  }

  async function saveDraft() {
    if (!draft || !isDirty() || ui.saving) return;
    ui.saving = true;
    syncSaveButton();
    try {
      let saved;
      if (route.page === "c") {
        saved = await postJson("save-c", draftShape());
        updateStateEntity("cProfiles", saved);
      } else if (route.page === "pitch") {
        saved = await postJson("save-pitch", draftShape());
        updateStateEntity("pitches", saved);
      } else if (route.page === "preview") {
        saved = await postJson("save-preview", draftShape());
        updateStateEntity("previews", saved);
      }
      draft = cloneEntity(saved);
      savedDraft = JSON.stringify(draftShape());
      ui.saving = false;
      showToast("Saved.");
    } catch (error) {
      ui.saving = false;
      syncSaveButton();
      showToast(error.message || "Could not save.", "error", 5000);
    }
  }

  function moveInSequence(id, direction) {
    if (!draft) return;
    const ids = [...(draft.shotIds || [])];
    const from = ids.indexOf(id);
    const to = from + direction;
    if (from < 0 || to < 0 || to >= ids.length) return;
    const [item] = ids.splice(from, 1);
    ids.splice(to, 0, item);
    draft.shotIds = ids;
    render();
  }

  function reorderSequence(fromId, toId) {
    if (!draft || fromId === toId) return;
    const ids = [...(draft.shotIds || [])];
    const from = ids.indexOf(fromId);
    const to = ids.indexOf(toId);
    if (from < 0 || to < 0) return;
    const [item] = ids.splice(from, 1);
    ids.splice(to, 0, item);
    draft.shotIds = ids;
    render();
  }

  function randomizeCPage() {
    if (!draft || route.page !== "c" || (draft.shotIds || []).length < 2) return;
    const original = [...draft.shotIds];
    const shuffled = [...original];
    for (let index = shuffled.length - 1; index > 0; index -= 1) {
      const swapIndex = Math.floor(Math.random() * (index + 1));
      [shuffled[index], shuffled[swapIndex]] = [shuffled[swapIndex], shuffled[index]];
    }
    if (shuffled.every((id, index) => id === original[index])) {
      [shuffled[0], shuffled[1]] = [shuffled[1], shuffled[0]];
    }
    draft.shotIds = shuffled;
    render();
  }

  async function copyText(value, successMessage = "Link copied.") {
    try {
      await navigator.clipboard.writeText(value);
      showToast(successMessage);
    } catch {
      window.prompt("Copy this address", value);
    }
  }

  function uploadGalleryFile(file, onProgress, onStage) {
    return new Promise((resolve, reject) => {
      const form = new FormData();
      form.append("shots[]", file);
      const xhr = new XMLHttpRequest();
      xhr.open("POST", "./api.php?action=upload");
      xhr.timeout = 900000;
      xhr.setRequestHeader("X-CSRF-Token", csrfToken);
      xhr.upload.addEventListener("progress", (event) => {
        if (event.lengthComputable) onProgress(event.loaded / Math.max(1, event.total));
      });
      xhr.upload.addEventListener("load", () => {
        onProgress(1);
        onStage("Queuing image");
      });
      xhr.addEventListener("load", () => {
        if (xhr.status < 200 || xhr.status >= 300) {
          let message = "Upload failed.";
          try {
            message = JSON.parse(xhr.responseText)?.message || message;
          } catch {
            if (xhr.responseText) message = xhr.responseText;
          }
          if (xhr.status === 401) message = "Your admin session expired. Sign in and try again.";
          if (xhr.status === 413) message = "This image is larger than the hosting upload limit.";
          if (xhr.status === 507) message = "Hosting storage is below the safety reserve.";
          reject(new Error(message));
          return;
        }
        try {
          resolve(JSON.parse(xhr.responseText));
        } catch {
          reject(new Error("The server returned an invalid upload response."));
        }
      });
      xhr.addEventListener("error", () => reject(new Error("Upload failed.")));
      xhr.addEventListener("timeout", () => reject(new Error("Upload timed out. Try again on a stronger connection.")));
      xhr.addEventListener("abort", () => reject(new Error("Upload was cancelled.")));
      xhr.send(form);
    });
  }

  async function uploadFiles(files) {
    const selected = [...(files || [])];
    if (!selected.length) return;
    if (ui.uploadActive) {
      showToast("Wait for the current Gallery upload to finish.", "error", 4000);
      return;
    }
    if (demoMode) {
      showToast("Uploads are disabled in the static prototype.", "error");
      return;
    }
    if (selected.length > 30) {
      showToast("Upload no more than 30 images at once.", "error", 5000);
      return;
    }
    const supportedTypes = new Set(["image/jpeg", "image/png", "image/tiff", "image/x-tiff"]);
    if (selected.some((file) => !supportedTypes.has(String(file.type || "").toLowerCase()) && !/\.(?:jpe?g|png|tiff?)$/i.test(file.name || ""))) {
      showToast("Only JPEG, PNG, and TIFF images are supported.", "error", 5000);
      return;
    }
    if (selected.some((file) => Number(file.size || 0) > 200 * 1024 * 1024)) {
      showToast("Each original must be no larger than 200 MB.", "error", 5000);
      return;
    }

    ui.uploadActive = true;
    ui.uploadProgress = 0;
    ui.uploadCurrent = 1;
    ui.uploadTotal = selected.length;
    ui.uploadStage = "Uploading image";
    render();

    let queued = 0;
    const totalBytes = Math.max(1, selected.reduce((sum, file) => sum + Math.max(1, Number(file.size || 0)), 0));
    let completedBytes = 0;
    try {
      for (let index = 0; index < selected.length; index += 1) {
        ui.uploadCurrent = index + 1;
        ui.uploadStage = "Uploading image";
        const fileBytes = Math.max(1, Number(selected[index].size || 0));
        const result = await uploadGalleryFile(selected[index], (fileProgress) => {
          ui.uploadProgress = Math.max(1, Math.round(((completedBytes + fileBytes * fileProgress) / totalBytes) * 100));
          const bar = app.querySelector(".upload-progress > span");
          const label = app.querySelector(".upload-progress b");
          const copy = app.querySelector(".upload-progress strong");
          if (bar) bar.style.width = `${ui.uploadProgress}%`;
          if (label) label.textContent = `${ui.uploadProgress}%`;
          if (copy) copy.textContent = `${ui.uploadStage}${selected.length > 1 ? ` · ${ui.uploadCurrent} of ${ui.uploadTotal}` : ""}`;
        }, (stage) => {
          ui.uploadStage = stage;
          const copy = app.querySelector(".upload-progress strong");
          if (copy) copy.textContent = `${stage}${selected.length > 1 ? ` · ${ui.uploadCurrent} of ${ui.uploadTotal}` : ""}`;
        });
        queued += Number(result.queued || 0);
        completedBytes += fileBytes;
        await applyImportStatus(result.status);
        ui.uploadProgress = Math.round((completedBytes / totalBytes) * 100);
        render();
      }
      showToast(`${queued} photo${queued === 1 ? "" : "s"} queued from Gallery.`);
    } catch (error) {
      const prefix = queued ? `${queued} already queued. ` : "";
      showToast(`${prefix}${error.message || "Upload failed."}`, "error", 6000);
    } finally {
      ui.uploadActive = false;
      ui.uploadProgress = 0;
      ui.uploadCurrent = 0;
      ui.uploadTotal = 0;
      ui.uploadStage = "";
      render();
    }
  }

  galleryUploadInput.addEventListener("change", () => {
    const files = [...(galleryUploadInput.files || [])];
    galleryUploadInput.value = "";
    if (!files.length) return;
    if (route.page !== "frames") go("frames");
    void uploadFiles(files);
  });

  app.addEventListener("click", async (event) => {
    const routeNode = event.target.closest("[data-route]");
    if (routeNode) {
      event.preventDefault();
      go(routeNode.dataset.route);
      return;
    }

    const actionNode = event.target.closest("[data-action]");
    if (!actionNode) return;
    const action = actionNode.dataset.action;
    event.preventDefault();

    if (action === "toggle-nav") {
      ui.navOpen = !ui.navOpen;
      render();
    } else if (action === "save") {
      await saveDraft();
    } else if (action === "open-disk") {
      await openDiskBrowser();
    } else if (action === "close-disk") {
      ui.diskBrowserOpen = false;
      ui.diskError = "";
      ui.backgroundRenderPending = false;
      render();
    } else if (action === "disk-open-folder") {
      await loadDiskFolder(actionNode.dataset.path || "disk:/", 0);
    } else if (action === "disk-toggle-file") {
      const entry = (ui.diskListing?.entries || []).find((item) => item.path === actionNode.dataset.path);
      if (!entry) return;
      if (ui.diskSelection.has(entry.path)) ui.diskSelection.delete(entry.path);
      else ui.diskSelection.set(entry.path, entry);
      renderPreservingPickerScroll();
    } else if (action === "disk-toggle-folder") {
      const entry = (ui.diskListing?.entries || []).find((item) => item.path === actionNode.dataset.path);
      if (!entry) return;
      if (ui.diskFolders.has(entry.path)) ui.diskFolders.delete(entry.path);
      else ui.diskFolders.set(entry.path, entry);
      renderPreservingPickerScroll();
    } else if (action === "disk-import") {
      await queueDiskImport();
    } else if (action === "choose-upload") {
      if (ui.uploadActive) {
        showToast("Wait for the current Gallery upload to finish.", "error", 4000);
        return;
      }
      galleryUploadInput.click();
    } else if (action === "open-picker") {
      ui.pickerOpen = true;
      ui.pickerFilter = "";
      ui.pickerSelection = new Set();
      render();
    } else if (action === "close-picker") {
      ui.pickerOpen = false;
      ui.pickerSelection = new Set();
      render();
    } else if (action === "toggle-picker-shot") {
      const id = actionNode.dataset.id;
      if (ui.pickerSelection.has(id)) ui.pickerSelection.delete(id);
      else ui.pickerSelection.add(id);
      renderPreservingPickerScroll();
    } else if (action === "apply-picker") {
      draft.shotIds = [...(draft.shotIds || []), ...ui.pickerSelection];
      ui.pickerOpen = false;
      ui.pickerSelection = new Set();
      render();
    } else if (action === "move-shot") {
      moveInSequence(actionNode.dataset.id, Number(actionNode.dataset.direction));
    } else if (action === "remove-sequence-shot") {
      draft.shotIds = (draft.shotIds || []).filter((id) => id !== actionNode.dataset.id);
      render();
    } else if (action === "randomize-c-page") {
      randomizeCPage();
    } else if (action === "toggle-preview-form") {
      if (ui.previewCreating) return;
      ui.previewFormOpen = !ui.previewFormOpen;
      ui.previewStage = "";
      ui.previewStageTone = "";
      render();
    } else if (action === "copy-page-link") {
      await copyText(route.page === "pitch" ? publicPitchUrl(draft) : publicCUrl(route.cId));
    } else if (action === "copy-preview-link") {
      await copyText(publicPreviewUrl(draft));
    } else if (action === "sync-preview") {
      actionNode.disabled = true;
      setPreviewProgress("Fetching folder…");
      try {
        const result = await postJson("sync-preview", { id: draft.id });
        if (result?.previews || result?.shots) state = normalizeState(result);
        else updateStateEntity("previews", result);
        hydrateDraft();
        if (draft?.syncStatus === "error") showToast(draft.syncError || "Could not sync the folder.", "error", 5000);
        else showToast("Preview updated.");
      } catch (error) {
        showToast(error.message || "Could not sync the folder.", "error", 5000);
      }
    } else if (action === "revoke-preview") {
      if (!window.confirm("Revoke this client link now? This cannot be undone.")) return;
      try {
        const saved = await postJson("revoke-preview", { id: draft.id });
        updateStateEntity("previews", saved);
        draft = cloneEntity(saved);
        savedDraft = JSON.stringify(draftShape());
        showToast("Preview access revoked.");
      } catch (error) {
        showToast(error.message, "error", 5000);
      }
    } else if (action === "delete-preview") {
      if (!window.confirm("Delete this preview? Imported photos stay in the bank.")) return;
      try {
        const next = await postJson("delete-preview", { id: draft.id });
        state = normalizeState(next?.cProfiles ? next : { ...state, previews: state.previews.filter((item) => item.id !== draft.id) });
        showToast("Preview deleted.");
        go("previews");
      } catch (error) {
        showToast(error.message, "error", 5000);
      }
    } else if (action === "delete-pitch") {
      if (!window.confirm("Delete this page? Photos stay in Frames.")) return;
      try {
        const next = await postJson("delete-pitch", { id: draft.id });
        state = normalizeState(next?.cProfiles ? next : { ...state, pitches: state.pitches.filter((item) => item.id !== draft.id) });
        showToast("Page deleted.");
        go(`c/${route.cId}`);
      } catch (error) {
        showToast(error.message, "error", 5000);
      }
    } else if (action === "delete-shot") {
      const id = actionNode.dataset.id;
      const usage = pageUsage(id);
      const warning = usage.length ? ` This removes it from ${usage.join(", ")}.` : "";
      if (!window.confirm(`Permanently delete this photo?${warning}`)) return;
      try {
        state = normalizeState(await postJson("delete-shot", { id }));
        showToast("Photo deleted.");
      } catch (error) {
        showToast(error.message, "error", 5000);
      }
    } else if (action === "delete-client") {
      if (!window.confirm("Remove this client from the bank? Existing photo captions keep their snapshot name.")) return;
      try {
        state = normalizeState(await postJson("delete-client", { id: actionNode.dataset.id }));
        showToast("Client removed.");
      } catch (error) {
        showToast(error.message, "error", 5000);
      }
    } else if (action === "revoke-passkey") {
      if (!window.confirm("Revoke this passkey?")) return;
      try {
        state = normalizeState(await postJson("revoke-passkey", { id: actionNode.dataset.id }));
        showToast("Passkey revoked.");
      } catch (error) {
        showToast(error.message, "error", 5000);
      }
    }
  });

  app.addEventListener("input", (event) => {
    const field = event.target.closest("[data-draft-field]");
    if (field && draft && field.type !== "checkbox") {
      const key = field.dataset.draftField;
      draft[key] = key === "expiresAt" && field.value ? new Date(`${field.value}T23:59:59Z`).toISOString() : field.value;
      if (field.tagName === "TEXTAREA") {
        field.style.height = "auto";
        field.style.height = `${Math.max(field.scrollHeight, 112)}px`;
      }
      syncSaveButton();
    }

    const filter = event.target.closest("[data-filter]");
    if (filter) {
      const value = filter.value;
      if (filter.dataset.filter === "frames") ui.frameFilter = value;
      if (filter.dataset.filter === "picker") ui.pickerFilter = value;
      if (filter.dataset.filter === "disk") ui.diskFilter = value;
      const cursor = filter.selectionStart;
      render();
      const replacement = app.querySelector(`[data-filter="${filter.dataset.filter}"]`);
      replacement?.focus();
      replacement?.setSelectionRange(cursor, cursor);
    }
  });

  app.addEventListener("change", async (event) => {
    const field = event.target.closest("[data-draft-field]");
    if (field && draft && field.type === "checkbox") {
      draft[field.dataset.draftField] = field.checked;
      syncSaveButton();
    }

    const shotClient = event.target.closest("[data-shot-client]");
    if (shotClient) {
      try {
        const saved = await postJson("save-shot-client", { shotId: shotClient.dataset.shotClient, clientId: shotClient.value });
        updateStateEntity("shots", saved);
        showToast("Client assignment saved.");
      } catch (error) {
        showToast(error.message, "error", 5000);
      }
    }

    const diskClient = event.target.closest("[data-disk-client]");
    if (diskClient) {
      ui.diskClientId = diskClient.value;
    }

    const diskSort = event.target.closest("[data-disk-sort]");
    if (diskSort) {
      rememberDiskSort(diskSort.value);
      render();
    }

  });

  app.addEventListener("error", (event) => {
    const thumbnail = event.target.closest?.("[data-disk-thumbnail]");
    if (!thumbnail) return;
    thumbnail.closest(".disk-thumb")?.classList.add("is-missing");
  }, true);

  app.addEventListener("focusout", () => {
    if (!ui.backgroundRenderPending) return;
    window.requestAnimationFrame(() => {
      if (ui.backgroundRenderPending && !ui.diskBrowserOpen && !activeControlNeedsStability()) {
        ui.backgroundRenderPending = false;
        render();
      }
    });
  });

  app.addEventListener("submit", async (event) => {
    const form = event.target.closest("[data-form]");
    if (!form) return;
    event.preventDefault();
    const submit = form.querySelector('[type="submit"]');
    const formData = new FormData(form);
    submit && (submit.disabled = true);

    try {
      if (form.dataset.form === "connect-yandex-code") {
        ui.diskConnecting = true;
        ui.diskError = "";
        render();
        ui.diskStatus = await postJson("yandex-complete-code", { code: String(formData.get("code") || "").trim() });
        showToast("Yandex Disk connected.");
      } else if (form.dataset.form === "add-client") {
        const client = await postJson("add-client", { name: String(formData.get("name") || "").trim() });
        updateStateEntity("clients", client);
        form.reset();
        showToast("Client added.");
      } else if (form.dataset.form === "create-preview") {
        ui.previewCreating = true;
        setPreviewProgress("Creating preview…");
        const preview = await postJson("create-preview", {
          clientName: String(formData.get("clientName") || "").trim(),
          folderUrl: String(formData.get("sourceUrl") || "").trim()
        });
        updateStateEntity("previews", preview);
        setPreviewProgress("Fetching folder…");
        const progressTimers = [
          window.setTimeout(() => setPreviewProgress("Loading images…"), 1100),
          window.setTimeout(() => setPreviewProgress("Creating protected images…"), 3200)
        ];
        const syncedState = await postJson("sync-preview", { id: preview.id });
        progressTimers.forEach((timer) => window.clearTimeout(timer));
        state = normalizeState(syncedState?.previews ? syncedState : state);
        const syncedPreview = state.previews.find((item) => item.id === preview.id) || preview;
        setPreviewProgress(syncedPreview.syncStatus === "error" ? "Created — import needs attention" : "Ready", syncedPreview.syncStatus === "error" ? "error" : "success");
        await new Promise((resolve) => window.setTimeout(resolve, 280));
        ui.previewFormOpen = false;
        ui.previewCreating = false;
        ui.previewStage = "";
        ui.previewStageTone = "";
        if (syncedPreview.syncStatus === "error") showToast(syncedPreview.syncError || "Preview created, but the folder could not be imported.", "error", 6000);
        else showToast("Preview created.");
        go(`preview/${encodeURIComponent(preview.id)}`);
      }
    } catch (error) {
      ui.previewCreating = false;
      if (form.dataset.form === "connect-yandex-code") ui.diskError = error.message || "Could not connect Yandex Disk.";
      if (form.dataset.form === "create-preview") setPreviewProgress(error.message || "Could not create the preview.", "error");
      showToast(error.message || "Could not complete the action.", "error", 5000);
    } finally {
      if (form.dataset.form === "connect-yandex-code") {
        ui.diskConnecting = false;
        render();
      }
      submit && (submit.disabled = false);
    }
  });

  app.addEventListener("dragstart", (event) => {
    const shot = event.target.closest("[data-shot-id]");
    if (!shot) return;
    draggingShotId = shot.dataset.shotId;
    shot.classList.add("is-dragging");
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", draggingShotId);
  });

  app.addEventListener("dragover", (event) => {
    const shot = event.target.closest("[data-shot-id]");
    if (!shot || shot.dataset.shotId === draggingShotId) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = "move";
  });

  app.addEventListener("drop", (event) => {
    const shot = event.target.closest("[data-shot-id]");
    if (!shot) return;
    event.preventDefault();
    reorderSequence(draggingShotId || event.dataTransfer.getData("text/plain"), shot.dataset.shotId);
    draggingShotId = "";
  });

  app.addEventListener("dragend", () => {
    draggingShotId = "";
    app.querySelectorAll(".is-dragging").forEach((node) => node.classList.remove("is-dragging"));
  });

  window.addEventListener("hashchange", () => {
    const next = parseRoute(window.location.hash);
    if (isDirty() && !window.confirm("Leave without saving your changes?")) {
      history.replaceState(null, "", routeHash(route));
      return;
    }
    route = next;
    ui.navOpen = false;
    hydrateDraft();
    render();
  });

  window.addEventListener("beforeunload", (event) => {
    if (!isDirty()) return;
    event.preventDefault();
    event.returnValue = "";
  });

  function makeDemoState() {
    const clients = [
      ["client-sminex", "Sminex"],
      ["client-sberbank", "Sberbank"],
      ["client-svetholl", "Svetholl"],
      ["client-spief", "SPIEF"]
    ].map(([id, name]) => ({ id, name }));
    const shots = Array.from({ length: 10 }, (_, index) => {
      const client = clients[index % clients.length];
      const portrait = index % 3 === 1;
      return {
        id: `demo-shot-${index + 1}`,
        filename: `LA_${String(index + 1).padStart(3, "0")}.jpg`,
        width: portrait ? 1600 : 2400,
        height: portrait ? 2200 : 1600,
        clientId: client.id,
        clientName: client.name,
        uploadedAt: new Date(Date.now() - index * 86400000).toISOString(),
        imageUrl: demoImage(index, portrait),
        thumbUrl: demoImage(index, portrait)
      };
    });
    const cProfiles = C_IDS.map((id, index) => ({
      id,
      label: id.toUpperCase(),
      topic: C_TOPICS[id],
      published: index < 3,
      description: [
        C_DESCRIPTIONS.c1,
        C_DESCRIPTIONS.c2,
        C_DESCRIPTIONS.c3,
        C_DESCRIPTIONS.c4,
        C_DESCRIPTIONS.c5
      ][index],
      shotIds: shots.slice(index, index + 5).map((shot) => shot.id)
    }));
    const pitch = {
      id: "demo-pitch-1",
      parentC: "c1",
      slug: "atrium",
      topic: cProfiles[0].topic,
      description: cProfiles[0].description,
      shotIds: [...cProfiles[0].shotIds],
      published: true,
      allowLireautourRootLink: true,
      allowCRootLink: true,
      createdAt: new Date().toISOString()
    };
    const preview = {
      id: "demo-preview-1",
      token: "Sminex",
      publicUrl: "https://lireautour.ru/Sminex",
      clientName: "Sminex",
      sourceConfigured: true,
      shotIds: shots.slice(0, 6).map((shot) => shot.id),
      comments: [
        {
          shotId: shots[1].id,
          text: "Please make the window reflection less prominent and keep the warmer skin tone.",
          createdAt: new Date(Date.now() - 86400000).toISOString(),
          updatedAt: new Date(Date.now() - 3600000).toISOString()
        }
      ],
      published: true,
      showWatermark: true,
      revoked: false,
      allowDownload: false,
      createdAt: new Date(Date.now() - 86400000 * 2).toISOString(),
      updatedAt: new Date().toISOString(),
      lastSyncedAt: new Date().toISOString(),
      expiresAt: new Date(Date.now() + 86400000 * 14).toISOString()
    };
    return normalizeState({
      shots,
      clients,
      cProfiles,
      pitches: [pitch],
      previews: [preview],
      session: {
        identity: "Lucius P.",
        passkeyRegistrationOpen: true
      },
      passkeys: {
        activeCount: 2,
        canRevoke: true,
        registrationOpen: true,
        items: [
          { id: "1", deviceLabel: "Personal iPhone", createdAt: new Date(Date.now() - 86400000 * 60).toISOString(), lastUsedAt: new Date().toISOString() },
          { id: "2", deviceLabel: "Studio Mac", createdAt: new Date(Date.now() - 86400000 * 20).toISOString(), lastUsedAt: new Date(Date.now() - 86400000).toISOString() }
        ]
      }
    });
  }

  function demoImage(index, portrait) {
    const palettes = [
      ["#ddd8cd", "#5d5144", "#b8a995"],
      ["#d9dee2", "#52606a", "#9ca8af"],
      ["#d9d3c5", "#393d3e", "#a17f5d"],
      ["#c7c4ba", "#4e443e", "#ece8df"],
      ["#d7d8d4", "#474c4d", "#8f9693"]
    ];
    const [bg, ink, mid] = palettes[index % palettes.length];
    const width = portrait ? 800 : 1200;
    const height = portrait ? 1100 : 800;
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}"><rect width="100%" height="100%" fill="${bg}"/><rect x="${width * .08}" y="${height * .12}" width="${width * .84}" height="${height * .76}" fill="${mid}"/><path d="M${width * .08} ${height * .58} L${width * .48} ${height * .22} L${width * .92} ${height * .58} V${height * .88} H${width * .08}Z" fill="${ink}" opacity=".88"/><rect x="${width * .18}" y="${height * .5}" width="${width * .16}" height="${height * .38}" fill="${bg}" opacity=".78"/><rect x="${width * .66}" y="${height * .42}" width="${width * .18}" height="${height * .46}" fill="${bg}" opacity=".48"/><line x1="0" y1="${height * .9}" x2="${width}" y2="${height * .9}" stroke="#fff" stroke-opacity=".55" stroke-width="3"/></svg>`;
    return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
  }

  async function demoRequest(action, options = {}) {
    await new Promise((resolve) => window.setTimeout(resolve, 90));
    const input = options.body ? JSON.parse(options.body) : {};
    if (action === "state") return cloneEntity(state);
    if (action === "yandex-status") {
      return {
        configured: true,
        connected: true,
        readyCount: 0,
        activeCount: 0,
        jobs: [],
        storage: null
      };
    }
    if (action === "yandex-list") {
      const path = input.path || "disk:/";
      const isRoot = path === "disk:/";
      const entries = Array.from({ length: isRoot ? 18 : 12 }, (_, index) => {
        const created = new Date(Date.now() - index * 86400000 * 2).toISOString();
        const modified = new Date(Date.now() - index * 86400000).toISOString();
        if (isRoot) {
          return {
            name: `${String.fromCharCode(65 + index)} Project`,
            path: `disk:/${String.fromCharCode(65 + index)} Project`,
            type: "dir",
            size: 0,
            created,
            modified,
            thumbnailUrl: ""
          };
        }
        return {
          name: `Portrait_${String(index + 1).padStart(2, "0")}.jpg`,
          path: `${path}/Portrait_${String(index + 1).padStart(2, "0")}.jpg`,
          type: "file",
          size: 2400000 + index * 170000,
          created,
          modified,
          thumbnailUrl: state.shots[index % state.shots.length].thumbUrl
        };
      });
      return { path, name: isRoot ? "Disk" : path.split("/").pop(), entries, total: entries.length, nextOffset: entries.length };
    }
    if (action === "save-c") return cloneEntity(input);
    if (action === "save-pitch") return { ...state.pitches.find((item) => item.id === input.id), ...cloneEntity(input) };
    if (action === "save-preview") return { ...state.previews.find((item) => item.id === input.id), ...cloneEntity(input), updatedAt: new Date().toISOString() };
    if (action === "create-pitch") {
      const parent = state.cProfiles.find((item) => item.id === input.parentC);
      return { id: `demo-pitch-${Date.now()}`, parentC: input.parentC, slug: input.slug, topic: parent.topic, description: parent.description, shotIds: [...parent.shotIds], published: true, allowLireautourRootLink: true, allowCRootLink: true };
    }
    if (action === "create-preview") {
      const token = previewName(input.clientName);
      return { id: `demo-preview-${Date.now()}`, token, publicUrl: `https://lireautour.ru/preview.php?token=${encodeURIComponent(token)}`, clientName: input.clientName, sourceConfigured: Boolean(input.folderUrl), shotIds: state.shots.slice(0, 5).map((shot) => shot.id), published: true, showWatermark: true, revoked: false, allowDownload: false, syncStatus: "pending", createdAt: new Date().toISOString(), updatedAt: new Date().toISOString(), expiresAt: new Date(Date.now() + 86400000 * 14).toISOString() };
    }
    if (action === "sync-preview") {
      const preview = state.previews.find((item) => item.id === input.id);
      if (preview) {
        preview.syncStatus = "ready";
        preview.lastSyncedAt = new Date().toISOString();
      }
      return cloneEntity(state);
    }
    if (action === "revoke-preview") return { ...draft, revoked: true, published: false, revokedAt: new Date().toISOString() };
    if (action === "add-client") return { id: `demo-client-${Date.now()}`, name: input.name };
    if (action === "save-shot-client") return { ...state.shots.find((shot) => shot.id === input.shotId), clientId: input.clientId, clientName: clientName(input.clientId) };
    if (["delete-shot", "delete-client", "delete-pitch", "delete-preview", "revoke-passkey"].includes(action)) {
      if (action === "delete-shot") state.shots = state.shots.filter((item) => item.id !== input.id);
      if (action === "delete-client") state.clients = state.clients.filter((item) => item.id !== input.id);
      if (action === "delete-pitch") state.pitches = state.pitches.filter((item) => item.id !== input.id);
      if (action === "delete-preview") state.previews = state.previews.filter((item) => item.id !== input.id);
      if (action === "revoke-passkey") {
        state.passkeys.items = state.passkeys.items.filter((item) => String(item.id) !== String(input.id));
        state.passkeys.activeCount = state.passkeys.items.length;
        state.passkeys.canRevoke = state.passkeys.items.length > 1;
      }
      return cloneEntity(state);
    }
    return cloneEntity(state);
  }

  if (demoMode) {
    hydrateDraft();
    render();
  } else {
    loadState();
  }
})();
