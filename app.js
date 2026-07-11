(() => {
  "use strict";

  const C_IDS = ["c1", "c2", "c3", "c4", "c5"];
  const C_TOPICS = {
    c1: "INTERIORS",
    c2: "ARCHITECTURE",
    c3: "INDUSTRIAL",
    c4: "HOSPITALITY",
    c5: "OBJECTS"
  };

  const app = document.getElementById("app");
  if (!app) return;

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
  const demoMode = document.querySelector('meta[name="lireautour-demo"]')?.content === "true";
  const jsonHeaders = { "Content-Type": "application/json", "X-CSRF-Token": csrfToken };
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
    uploadActive: false,
    uploadProgress: 0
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

  function slugify(value) {
    return normalizeText(value)
      .replace(/[^a-z0-9-]+/g, "-")
      .replace(/^-+|-+$/g, "");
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
    if (["frames", "clients", "previews", "settings"].includes(parts[0])) return { page: parts[0] };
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
        topic: profile.topic || C_TOPICS[id],
        published: Boolean(profile.published),
        description: profile.description || "",
        featuredClientIds: [...(profile.featuredClientIds || [])],
        shotIds: [...(profile.shotIds || [])]
      };
    });

    normalized.pitches = normalized.pitches.map((pitch) => ({
      ...pitch,
      topic: pitch.topic || C_TOPICS[pitch.parentC],
      slug: slugify(pitch.slug),
      description: pitch.description || "",
      featuredClientIds: [...(pitch.featuredClientIds || [])],
      shotIds: [...(pitch.shotIds || [])]
    }));

    normalized.previews = normalized.previews.map((preview) => ({
      ...preview,
      clientName: preview.clientName || "Untitled preview",
      shotIds: [...(preview.shotIds || [])],
      published: preview.published !== false,
      revoked: Boolean(preview.revoked),
      watermarkLabel: preview.watermarkLabel || "LIREAUTOURDUMONDE",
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
        topic: value.topic || "",
        published: Boolean(value.published),
        description: value.description || "",
        featuredClientIds: [...(value.featuredClientIds || [])],
        shotIds: [...(value.shotIds || [])]
      };
    }
    if (route.page === "pitch") {
      return {
        id: value.id,
        topic: value.topic || "",
        published: Boolean(value.published),
        allowLireautourRootLink: Boolean(value.allowLireautourRootLink),
        allowCRootLink: Boolean(value.allowCRootLink),
        description: value.description || "",
        featuredClientIds: [...(value.featuredClientIds || [])],
        shotIds: [...(value.shotIds || [])]
      };
    }
    if (route.page === "preview") {
      return {
        id: value.id,
        clientName: value.clientName || "",
        published: Boolean(value.published),
        expiresAt: value.expiresAt || "",
        watermarkLabel: value.watermarkLabel || "LIREAUTOURDUMONDE",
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
      if ((pitch.shotIds || []).includes(shotId)) pages.push(`${pitch.parentC.toUpperCase()} pitch`);
    });
    state.previews.forEach((preview) => {
      if ((preview.shotIds || []).includes(shotId)) pages.push(`${preview.clientName} preview`);
    });
    return pages;
  }

  function clientsInSequence(shotIds) {
    const shots = shotMap();
    const clients = clientMap();
    const seen = new Set();
    const result = [];
    shotIds.forEach((id) => {
      const shot = shots.get(id);
      const client = clients.get(shot?.clientId);
      if (client && !seen.has(client.id)) {
        seen.add(client.id);
        result.push(client);
      }
    });
    return result;
  }

  function publicCUrl(cId) {
    return `https://${cId}.lireautour.ru/`;
  }

  function publicPitchUrl(pitch) {
    return `https://${pitch.parentC}.lireautour.ru/${encodeURIComponent(pitch.slug)}`;
  }

  function publicPreviewUrl(preview) {
    return preview.publicUrl || `https://preview.lireautour.ru/${encodeURIComponent(preview.publicToken || preview.token || "")}`;
  }

  function currentTitle() {
    if (route.page === "overview") return "Overview";
    if (route.page === "frames") return "Photos";
    if (route.page === "clients") return "Clients";
    if (route.page === "previews") return "Previews";
    if (route.page === "settings") return "Security";
    if (route.page === "c") return `${route.cId.toUpperCase()} · ${draft?.topic || C_TOPICS[route.cId]}`;
    if (route.page === "pitch") return `${route.cId.toUpperCase()} · Pitch`;
    if (route.page === "preview") return draft?.clientName || "Preview";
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
            <span class="admin-brand-copy"><strong>LIREAUTOUR</strong><small>ADMIN</small></span>
          </button>
          <button type="button" class="icon-button sidebar-close" data-action="toggle-nav" aria-label="Close navigation">${icons.close}</button>
        </div>

        <nav class="sidebar-nav" aria-label="Workspace">
          ${navItem("overview", "Overview", "overview")}
          ${navItem("frames", "Photos", "frames")}
          ${navItem("clients", "Clients", "clients")}
          ${navItem("previews", "Previews", "previews")}
        </nav>

        <div class="sidebar-section">
          <p class="sidebar-label">C PAGES</p>
          <nav class="collection-nav" aria-label="C pages">${cItems}</nav>
        </div>

        <div class="sidebar-foot">
          ${navItem("settings", "Security", "settings")}
          <div class="identity-row">
            <span class="identity-avatar">${escapeHtml(identity.slice(0, 1).toUpperCase())}</span>
            <span><strong>${escapeHtml(identity)}</strong><small>Owner workspace</small></span>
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
      actions = `<button type="button" class="button ghost-button" data-action="new-pitch">${icons.add} New pitch</button>${saveButton()}`;
    } else if (route.page === "preview") {
      back = `<button type="button" class="icon-button mobile-back" data-route="previews" aria-label="Back to previews">${icons.back}</button>`;
      actions = `<button type="button" class="button ghost-button" data-action="copy-preview-link">${icons.copy} Copy link</button>${saveButton()}`;
    } else if (route.page === "frames") {
      actions = `<button type="button" class="button primary-button" data-action="choose-upload">${icons.upload} Add photos</button>`;
    } else if (route.page === "previews") {
      actions = `<button type="button" class="button primary-button" data-action="toggle-preview-form">${icons.add} New preview</button>`;
    }

    return `
      <header class="topbar">
        <div class="topbar-title">
          <button type="button" class="icon-button menu-button" data-action="toggle-nav" aria-label="Open navigation">${icons.menu}</button>
          ${back}
          <div><p>${route.page === "pitch" ? escapeHtml(draft?.slug || "") : route.page === "preview" ? "CLIENT MATERIALS" : "WORKSPACE"}</p><h1>${escapeHtml(currentTitle())}</h1></div>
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
    const identity = state.session?.identity ? `, ${state.session.identity.split(" ")[0]}` : "";

    return `
      <section class="page overview-page">
        <header class="overview-hero">
          <p class="eyebrow">PHOTOGRAPHY-TECH INFRASTRUCTURE</p>
          <h2>Everything in its place${escapeHtml(identity)}.</h2>
          <p>Photos, client links, C pages and protected material previews—one deliberate operating surface.</p>
        </header>

        <div class="quick-actions" aria-label="Quick actions">
          <button type="button" class="quick-action quick-action-primary" data-action="toggle-preview-form">
            <span class="quick-action-icon">${icons.previews}</span>
            <span><strong>Create client preview</strong><small>Name + Yandex Disk link</small></span>
            ${icons.arrow}
          </button>
          <button type="button" class="quick-action" data-action="choose-upload">
            <span class="quick-action-icon">${icons.upload}</span>
            <span><strong>Add photos to bank</strong><small>Curate once, use anywhere</small></span>
            ${icons.arrow}
          </button>
        </div>

        <section class="overview-section">
          <div class="section-heading"><div><p class="eyebrow">SYSTEM</p><h3>Current material</h3></div></div>
          <div class="metric-line">
            <article><strong class="tabular">${bank.length}</strong><span>photos</span></article>
            <article><strong class="tabular">${assigned}</strong><span>in use</span></article>
            <article><strong class="tabular">${state.clients.length}</strong><span>clients</span></article>
            <article><strong class="tabular">${state.previews.length}</strong><span>previews</span></article>
          </div>
        </section>

        <div class="overview-columns">
          <section class="overview-section">
            <div class="section-heading"><div><p class="eyebrow">COLLECTIONS</p><h3>C pages</h3></div></div>
            <div class="flat-list">
              ${state.cProfiles.map((profile) => `
                <button type="button" class="flat-row" data-route="c/${profile.id}">
                  <strong class="flat-code">${profile.id.toUpperCase()}</strong>
                  <span><b>${escapeHtml(profile.topic || C_TOPICS[profile.id])}</b><small>${(profile.shotIds || []).length} photos · ${state.pitches.filter((pitch) => pitch.parentC === profile.id).length} pitches</small></span>
                  ${icons.arrow}
                </button>
              `).join("")}
            </div>
          </section>

          <section class="overview-section">
            <div class="section-heading"><div><p class="eyebrow">DELIVERY</p><h3>Recent previews</h3></div><button type="button" class="text-button" data-route="previews">View all</button></div>
            <div class="flat-list">
              ${recentPreviews.length ? recentPreviews.map((preview) => renderPreviewRow(preview)).join("") : renderEmptyRow("No previews yet", "Create one with a client name and a Yandex Disk link.")}
            </div>
          </section>
        </div>
      </section>
      ${ui.previewFormOpen ? renderPreviewCreateModal() : ""}
    `;
  }

  function renderEmptyRow(title, copy) {
    return `<div class="empty-row"><strong>${escapeHtml(title)}</strong><span>${escapeHtml(copy)}</span></div>`;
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
        <header class="page-intro">
          <div><p class="eyebrow">PHOTO BANK</p><h2>One source of truth.</h2><p>Assign a client once, then compose C pages, pitches and previews without duplicating files.</p></div>
          <label class="search-field"><span class="sr-only">Search photos</span><input type="search" value="${escapeHtml(ui.frameFilter)}" placeholder="Search filename, client or usage" data-filter="frames" /></label>
        </header>

        ${ui.uploadActive ? `<div class="upload-progress"><span style="width:${ui.uploadProgress}%"></span><p>Processing photos <b class="tabular">${ui.uploadProgress}%</b></p></div>` : ""}
        <input class="sr-only" type="file" accept="image/jpeg" multiple data-upload-input />

        ${filtered.length ? `
          <div class="photo-grid" aria-label="Photo bank">
            ${filtered.map((shot) => renderBankShot(shot)).join("")}
          </div>
        ` : `<div class="large-empty"><span>${icons.frames}</span><h3>${availableShots.length ? "Nothing matches" : "The photo bank is empty"}</h3><p>${availableShots.length ? "Try a shorter search." : "Add finished JPEG frames to start composing pages."}</p><button type="button" class="button primary-button" data-action="choose-upload">${icons.upload} Add photos</button></div>`}
      </section>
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
          <div><p class="eyebrow">CLIENT BANK</p><h2>Names stay consistent.</h2><p>A client can be linked to photos, featured on C pages and used to start a protected preview.</p></div>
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
                <div class="row-actions"><button type="button" class="text-button" data-action="start-client-preview" data-client-name="${escapeHtml(client.name)}">Create preview</button><button type="button" class="icon-button danger-icon" data-action="delete-client" data-id="${escapeHtml(client.id)}" aria-label="Delete ${escapeHtml(client.name)}">${icons.close}</button></div>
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
    const linkedClients = clientsInSequence(draft.shotIds || []);
    const pitches = state.pitches.filter((pitch) => pitch.parentC === route.cId);

    return `
      <section class="page editor-page">
        <div class="editor-grid">
          <div class="editor-main">
            <section class="editor-section statement-section">
              <div class="section-heading"><div><p class="eyebrow">${isPitch ? "INDEPENDENT PITCH COPY" : "COLLECTION STATEMENT"}</p><h2>${isPitch ? "Same pattern. Its own decisions." : "Set the point of view."}</h2></div></div>
              <div class="field-grid">
                <label class="field"><span>Topic</span><input type="text" value="${escapeHtml(draft.topic || "")}" data-draft-field="topic" maxlength="48" /></label>
                <label class="field field-wide"><span>Description</span><textarea rows="4" data-draft-field="description" placeholder="Describe what belongs in this collection.">${escapeHtml(draft.description || "")}</textarea></label>
              </div>
              <div class="field-group">
                <span class="field-label">Featured clients <small>up to five from this sequence</small></span>
                <div class="choice-list">
                  ${linkedClients.length ? linkedClients.map((client) => `<label class="choice-chip"><input type="checkbox" value="${escapeHtml(client.id)}" data-featured-client${(draft.featuredClientIds || []).includes(client.id) ? " checked" : ""} /><span>${escapeHtml(client.name)}</span></label>`).join("") : `<p class="muted-copy">Assign client names to photos to feature them here.</p>`}
                </div>
              </div>
            </section>

            <section class="editor-section sequence-section">
              <div class="section-heading">
                <div><p class="eyebrow">SEQUENCE</p><h3>${(draft.shotIds || []).length} photos</h3></div>
                <button type="button" class="button ghost-button" data-action="open-picker">${icons.add} Add from bank</button>
              </div>
              ${renderSequence(draft.shotIds || [])}
            </section>

            ${!isPitch ? renderPitchSection(pitches) : ""}
          </div>

          <aside class="editor-aside">
            ${renderPageMiniature(draft, isPitch)}
            <section class="aside-block">
              <p class="eyebrow">ACCESS</p>
              <label class="switch-row"><span><strong>Page available</strong><small>Saved changes update the page immediately.</small></span><input type="checkbox" data-draft-field="published"${draft.published ? " checked" : ""} /><i></i></label>
              ${isPitch ? `
                <label class="switch-row"><span><strong>Link to C root</strong><small>Let viewers return to ${route.cId.toUpperCase()}.</small></span><input type="checkbox" data-draft-field="allowCRootLink"${draft.allowCRootLink ? " checked" : ""} /><i></i></label>
                <label class="switch-row"><span><strong>Link to LIREAUTOUR</strong><small>Show the commercial project root.</small></span><input type="checkbox" data-draft-field="allowLireautourRootLink"${draft.allowLireautourRootLink ? " checked" : ""} /><i></i></label>
              ` : ""}
            </section>
            <section class="aside-block link-block">
              <p class="eyebrow">PUBLIC LINK</p>
              <p>${escapeHtml(isPitch ? publicPitchUrl(draft) : publicCUrl(route.cId))}</p>
              <button type="button" class="text-button" data-action="copy-page-link">${icons.copy} Copy address</button>
            </section>
            ${isPitch ? `<section class="aside-block danger-block"><p class="eyebrow">PITCH</p><p>Deleting this pitch keeps every photo in the bank.</p><button type="button" class="text-button danger-text" data-action="delete-pitch">Delete pitch</button></section>` : ""}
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
      return `<button type="button" class="sequence-empty" data-action="open-picker"><span>${icons.add}</span><strong>Build the sequence</strong><small>Choose finished frames from the photo bank.</small></button>`;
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
                <button type="button" class="icon-button danger-icon" data-action="remove-sequence-shot" data-id="${escapeHtml(id)}" aria-label="Remove photo from sequence">${icons.remove}</button>
              </div>
            </article>
          `;
        }).join("")}
      </div>
    `;
  }

  function renderPitchSection(pitches) {
    return `
      <section class="editor-section pitch-section">
        <div class="section-heading"><div><p class="eyebrow">PITCHES FROM ${route.cId.toUpperCase()}</p><h3>Client-specific copies</h3></div><button type="button" class="button ghost-button" data-action="new-pitch">${icons.add} New pitch</button></div>
        <p class="section-copy">A new pitch starts as an exact copy of this C—topic, text, clients and full photo order—then becomes independent.</p>
        <div class="flat-list pitch-list">
          ${pitches.length ? pitches.map((pitch) => `
            <button type="button" class="flat-row" data-route="c/${route.cId}/pitch/${encodeURIComponent(pitch.id)}">
              <span class="pitch-glyph">P</span>
              <span><b>/${escapeHtml(pitch.slug)}</b><small>${(pitch.shotIds || []).length} photos · changed independently</small></span>
              ${icons.arrow}
            </button>
          `).join("") : renderEmptyRow("No pitches from this C", "Create one when a client needs a tailored selection.")}
        </div>
      </section>
    `;
  }

  function renderPageMiniature(entity, isPitch) {
    const shots = shotMap();
    const sample = (entity.shotIds || []).slice(0, 3).map((id) => shots.get(id)).filter(Boolean);
    return `
      <figure class="page-miniature">
        <div class="miniature-head"><strong>${route.cId.toUpperCase()}</strong><span>${escapeHtml(entity.topic || "")}</span></div>
        <p>${escapeHtml(entity.description || "Collection description")}</p>
        <div class="miniature-stream">${sample.length ? sample.map((shot) => `<img src="${escapeHtml(shot.thumbUrl || shot.imageUrl || "")}" alt="" />`).join("") : `<div class="miniature-placeholder"></div><div class="miniature-placeholder"></div>`}</div>
        <figcaption>${isPitch ? "Pitch uses the same public pattern" : "Public pattern"}</figcaption>
      </figure>
    `;
  }

  function renderPreviews() {
    const sorted = [...state.previews].sort((a, b) => String(b.createdAt || "").localeCompare(String(a.createdAt || "")));
    return `
      <section class="page previews-page">
        <header class="page-intro compact-intro">
          <div><p class="eyebrow">CLIENT MATERIALS</p><h2>Protected, clear, temporary.</h2><p>Create a private mini-landing from a Yandex Disk folder. The source address stays inside admin.</p></div>
        </header>
        ${ui.previewFormOpen ? renderInlinePreviewForm() : ""}
        <div class="preview-list">
          ${sorted.length ? sorted.map((preview) => renderPreviewCard(preview)).join("") : `<div class="large-empty"><span>${icons.previews}</span><h3>No previews yet</h3><p>Client name and Yandex Disk link are all you need.</p><button type="button" class="button primary-button" data-action="toggle-preview-form">${icons.add} New preview</button></div>`}
        </div>
      </section>
    `;
  }

  function renderInlinePreviewForm(prefill = "") {
    return `
      <form class="preview-create" data-form="create-preview">
        <div><p class="eyebrow">FAST TRACK</p><h3>Create a preview</h3><p>The server imports protected derivatives; the original Yandex folder is never shown to the client.</p></div>
        <label class="field"><span>Client name</span><input name="clientName" value="${escapeHtml(prefill)}" placeholder="Sminex" autocomplete="organization" required /></label>
        <label class="field"><span>Public Yandex Disk folder</span><input type="url" name="sourceUrl" placeholder="https://disk.yandex.ru/d/..." inputmode="url" required /></label>
        <div class="form-actions"><button type="button" class="button ghost-button" data-action="toggle-preview-form">Cancel</button><button type="submit" class="button primary-button">Create preview ${icons.arrow}</button></div>
      </form>
    `;
  }

  function renderPreviewCreateModal() {
    return `
      <div class="modal-layer" role="presentation">
        <button type="button" class="modal-backdrop" data-action="toggle-preview-form" aria-label="Close preview form"></button>
        <div class="modal-card compact-modal" role="dialog" aria-modal="true" aria-labelledby="preview-create-title">
          <button type="button" class="icon-button modal-close" data-action="toggle-preview-form" aria-label="Close">${icons.close}</button>
          <form class="preview-create modal-form" data-form="create-preview">
            <div><p class="eyebrow">FAST TRACK</p><h3 id="preview-create-title">Create a preview</h3><p>Only two fields. Protection defaults are already set.</p></div>
            <label class="field"><span>Client name</span><input name="clientName" value="${escapeHtml(ui.previewClientPrefill || "")}" placeholder="Sminex" autocomplete="organization" required autofocus /></label>
            <label class="field"><span>Public Yandex Disk folder</span><input type="url" name="sourceUrl" placeholder="https://disk.yandex.ru/d/..." inputmode="url" required /></label>
            <div class="form-actions"><button type="button" class="button ghost-button" data-action="toggle-preview-form">Cancel</button><button type="submit" class="button primary-button">Create preview ${icons.arrow}</button></div>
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
          <span class="preview-watermark">LIREAUTOURDUMONDE</span>
        </button>
        <div class="preview-card-copy">
          <div><p class="eyebrow">${revoked ? "ACCESS CLOSED" : "CLIENT PREVIEW"}</p><h3>${escapeHtml(preview.clientName)}</h3></div>
          <dl><div><dt>Photos</dt><dd class="tabular">${(preview.shotIds || []).length}</dd></div><div><dt>Expires</dt><dd>${dateLabel(preview.expiresAt)}</dd></div><div><dt>Updated</dt><dd>${dateLabel(preview.updatedAt || preview.createdAt, "—")}</dd></div></dl>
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
          <div><p class="eyebrow">PROTECTED CLIENT MATERIALS</p><h2>${escapeHtml(draft.clientName)}</h2><p>${(draft.shotIds || []).length} imported photos · ${dateLabel(draft.expiresAt)}</p></div>
          <div class="preview-link-box"><span>${icons.lock}</span><p>${escapeHtml(link)}</p><button type="button" class="icon-button" data-action="copy-preview-link" aria-label="Copy preview link">${icons.copy}</button></div>
        </div>

        <div class="editor-grid">
          <div class="editor-main">
            <section class="editor-section">
              <div class="section-heading"><div><p class="eyebrow">SOURCE</p><h3>Yandex Disk import</h3></div><button type="button" class="button ghost-button" data-action="sync-preview">${icons.sync} Sync again</button></div>
              <div class="source-row"><span class="source-mark">Я</span><span><strong>${escapeHtml(sourceHost)}</strong><small>${draft.syncError ? escapeHtml(draft.syncError) : draft.lastSyncedAt ? `Last synced ${dateLabel(draft.lastSyncedAt)}` : "Ready to import"}</small></span><span class="tabular">${(draft.shotIds || []).length} files</span></div>
            </section>

            <section class="editor-section sequence-section">
              <div class="section-heading"><div><p class="eyebrow">CLIENT SEQUENCE</p><h3>${(draft.shotIds || []).length} protected photos</h3></div></div>
              ${renderSequence(draft.shotIds || [], { allowAdd: false })}
            </section>
          </div>

          <aside class="editor-aside">
            <section class="aside-block">
              <p class="eyebrow">DETAILS</p>
              <label class="field"><span>Client name</span><input value="${escapeHtml(draft.clientName)}" data-draft-field="clientName" /></label>
              <label class="field"><span>Expires</span><input type="date" value="${escapeHtml(isoDate(draft.expiresAt))}" data-draft-field="expiresAt" /></label>
            </section>
            <section class="aside-block">
              <p class="eyebrow">AUTHORSHIP</p>
              <label class="field"><span>Watermark label</span><input value="${escapeHtml(draft.watermarkLabel || "LIREAUTOURDUMONDE")}" data-draft-field="watermarkLabel" maxlength="80" /></label>
              <label class="switch-row"><span><strong>Preview available</strong><small>Turn off without deleting it.</small></span><input type="checkbox" data-draft-field="published"${draft.published ? " checked" : ""} /><i></i></label>
              <div class="fixed-protection-row"><span>${icons.lock}</span><span><strong>Downloads blocked</strong><small>Protected previews always remain view-only.</small></span></div>
            </section>
            <section class="aside-block protection-note"><span>${icons.lock}</span><p><strong>Protection is layered.</strong> Reduced derivatives, private source URL, no indexing, revocable access and personalized provenance discourage misuse. Screenshots cannot be technically prevented.</p></section>
            <section class="aside-block danger-block"><p class="eyebrow">ACCESS</p>${draft.revoked ? `<p>Access has been revoked. Create a new preview when the client needs a fresh link.</p>` : `<button type="button" class="text-button danger-text" data-action="revoke-preview">Revoke preview now</button>`}<button type="button" class="text-button danger-text" data-action="delete-preview">Delete preview</button></section>
          </aside>
        </div>
      </section>
    `;
  }

  function renderSettings() {
    const passkeys = Array.isArray(state.passkeys?.items) ? state.passkeys.items : [];
    const registrationOpen = Boolean(state.passkeys?.registrationOpen || state.session?.passkeyRegistrationOpen);
    return `
      <section class="page settings-page">
        <header class="page-intro compact-intro"><div><p class="eyebrow">SECURITY</p><h2>Access belongs here too.</h2><p>Passkeys are part of the admin system—not a detached utility page.</p></div></header>
        <div class="settings-grid">
          <section class="settings-section">
            <div class="section-heading"><div><p class="eyebrow">PASSKEYS</p><h3>Trusted devices</h3></div><span class="count-badge tabular">${passkeys.length}</span></div>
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
            <div class="section-heading"><div><p class="eyebrow">REGISTER DEVICE</p><h3>Add a passkey</h3></div></div>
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
            <div><p class="eyebrow">RECOVERY</p><h3>Emergency access</h3><p>Keep recovery codes outside this system.</p></div>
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
          <header class="modal-head"><div><p class="eyebrow">PHOTO BANK</p><h2 id="picker-title">Choose frames</h2></div><button type="button" class="icon-button modal-close" data-action="close-picker" aria-label="Close">${icons.close}</button></header>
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
          <footer class="modal-foot"><span><b class="tabular">${ui.pickerSelection.size}</b> selected</span><div><button type="button" class="button ghost-button" data-action="close-picker">Cancel</button><button type="button" class="button primary-button" data-action="apply-picker"${!ui.pickerSelection.size ? " disabled" : ""}>Add to sequence</button></div></footer>
        </section>
      </div>
    `;
  }

  function renderPitchModal() {
    if (!ui.pitchModalOpen || route.page !== "c") return "";
    return `
      <div class="modal-layer" role="presentation">
        <button type="button" class="modal-backdrop" data-action="close-pitch-modal" aria-label="Close new pitch dialog"></button>
        <div class="modal-card compact-modal" role="dialog" aria-modal="true" aria-labelledby="pitch-title">
          <button type="button" class="icon-button modal-close" data-action="close-pitch-modal" aria-label="Close">${icons.close}</button>
          <form class="modal-form" data-form="create-pitch">
            <div><p class="eyebrow">${route.cId.toUpperCase()} · NEW PITCH</p><h2 id="pitch-title">Start with an exact copy.</h2><p>Only choose the address. Topic, statement, clients and photo order are copied 1:1 from ${route.cId.toUpperCase()}.</p></div>
            <label class="field"><span>Pitch address</span><div class="url-input"><span>${route.cId}.lireautour.ru/</span><input name="pitch" placeholder="client-project" pattern="[a-zA-Z0-9-]+" autocomplete="off" required autofocus /></div></label>
            <div class="form-actions"><button type="button" class="button ghost-button" data-action="close-pitch-modal">Cancel</button><button type="submit" class="button primary-button">Create pitch ${icons.arrow}</button></div>
          </form>
        </div>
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
        ${renderPitchModal()}
        ${renderToast()}
      </div>
    `;
    document.title = `${currentTitle()} — LIREAUTOUR Admin`;
    resizeTextareas();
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

  async function copyText(value, successMessage = "Link copied.") {
    try {
      await navigator.clipboard.writeText(value);
      showToast(successMessage);
    } catch {
      window.prompt("Copy this address", value);
    }
  }

  async function uploadFiles(files) {
    if (!files?.length) return;
    if (demoMode) {
      showToast("Uploads are disabled in the static prototype.", "error");
      return;
    }
    const form = new FormData();
    [...files].forEach((file) => form.append("shots[]", file));
    ui.uploadActive = true;
    ui.uploadProgress = 8;
    render();

    const xhr = new XMLHttpRequest();
    xhr.open("POST", "./api.php?action=upload");
    xhr.setRequestHeader("X-CSRF-Token", csrfToken);
    xhr.upload.addEventListener("progress", (event) => {
      if (!event.lengthComputable) return;
      ui.uploadProgress = Math.max(8, Math.round((event.loaded / event.total) * 78));
      const bar = app.querySelector(".upload-progress span");
      const label = app.querySelector(".upload-progress b");
      if (bar) bar.style.width = `${ui.uploadProgress}%`;
      if (label) label.textContent = `${ui.uploadProgress}%`;
    });
    xhr.addEventListener("load", async () => {
      ui.uploadActive = false;
      if (xhr.status >= 200 && xhr.status < 300) {
        state = normalizeState(JSON.parse(xhr.responseText));
        hydrateDraft();
        showToast(`${files.length} photo${files.length === 1 ? "" : "s"} added.`);
      } else {
        showToast(xhr.responseText || "Upload failed.", "error", 5000);
      }
    });
    xhr.addEventListener("error", () => {
      ui.uploadActive = false;
      showToast("Upload failed.", "error", 5000);
    });
    xhr.send(form);
  }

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
    } else if (action === "choose-upload") {
      if (route.page !== "frames") {
        go("frames");
        window.setTimeout(() => app.querySelector("[data-upload-input]")?.click(), 60);
      } else {
        app.querySelector("[data-upload-input]")?.click();
      }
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
      render();
    } else if (action === "apply-picker") {
      draft.shotIds = [...(draft.shotIds || []), ...ui.pickerSelection];
      ui.pickerOpen = false;
      ui.pickerSelection = new Set();
      render();
    } else if (action === "move-shot") {
      moveInSequence(actionNode.dataset.id, Number(actionNode.dataset.direction));
    } else if (action === "remove-sequence-shot") {
      draft.shotIds = (draft.shotIds || []).filter((id) => id !== actionNode.dataset.id);
      draft.featuredClientIds = (draft.featuredClientIds || []).filter((id) => clientsInSequence(draft.shotIds).some((client) => client.id === id));
      render();
    } else if (action === "new-pitch") {
      if (isDirty()) {
        await saveDraft();
        if (isDirty()) return;
      }
      ui.pitchModalOpen = true;
      render();
    } else if (action === "close-pitch-modal") {
      ui.pitchModalOpen = false;
      render();
    } else if (action === "toggle-preview-form") {
      ui.previewFormOpen = !ui.previewFormOpen;
      if (!ui.previewFormOpen) ui.previewClientPrefill = "";
      render();
    } else if (action === "start-client-preview") {
      ui.previewClientPrefill = actionNode.dataset.clientName || "";
      ui.previewFormOpen = true;
      render();
    } else if (action === "copy-page-link") {
      await copyText(route.page === "pitch" ? publicPitchUrl(draft) : publicCUrl(route.cId));
    } else if (action === "copy-preview-link") {
      await copyText(publicPreviewUrl(draft));
    } else if (action === "sync-preview") {
      actionNode.disabled = true;
      try {
        const result = await postJson("sync-preview", { id: draft.id });
        if (result?.previews || result?.shots) state = normalizeState(result);
        else updateStateEntity("previews", result);
        hydrateDraft();
        showToast("Preview synced from Yandex Disk.");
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
      if (!window.confirm("Delete this pitch? Photos stay in the bank.")) return;
      try {
        const next = await postJson("delete-pitch", { id: draft.id });
        state = normalizeState(next?.cProfiles ? next : { ...state, pitches: state.pitches.filter((item) => item.id !== draft.id) });
        showToast("Pitch deleted.");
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

    const featured = event.target.closest("[data-featured-client]");
    if (featured && draft) {
      const ids = new Set(draft.featuredClientIds || []);
      if (featured.checked && ids.size < 5) ids.add(featured.value);
      else if (!featured.checked) ids.delete(featured.value);
      else featured.checked = false;
      draft.featuredClientIds = [...ids];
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

    const upload = event.target.closest("[data-upload-input]");
    if (upload) uploadFiles(upload.files);
  });

  app.addEventListener("submit", async (event) => {
    const form = event.target.closest("[data-form]");
    if (!form) return;
    event.preventDefault();
    const submit = form.querySelector('[type="submit"]');
    const formData = new FormData(form);
    submit && (submit.disabled = true);

    try {
      if (form.dataset.form === "add-client") {
        const client = await postJson("add-client", { name: String(formData.get("name") || "").trim() });
        updateStateEntity("clients", client);
        form.reset();
        showToast("Client added.");
      } else if (form.dataset.form === "create-pitch") {
        const slug = slugify(formData.get("pitch"));
        if (!slug) throw new Error("Enter a pitch address.");
        const pitch = await postJson("create-pitch", { parentC: route.cId, slug });
        updateStateEntity("pitches", pitch);
        ui.pitchModalOpen = false;
        showToast("Pitch copied from the current C.");
        go(`c/${route.cId}/pitch/${encodeURIComponent(pitch.id)}`);
      } else if (form.dataset.form === "create-preview") {
        const preview = await postJson("create-preview", {
          clientName: String(formData.get("clientName") || "").trim(),
          folderUrl: String(formData.get("sourceUrl") || "").trim()
        });
        updateStateEntity("previews", preview);
        ui.previewFormOpen = false;
        ui.previewClientPrefill = "";
        showToast("Preview created. Import has started.");
        go(`preview/${encodeURIComponent(preview.id)}`);
      }
    } catch (error) {
      showToast(error.message || "Could not complete the action.", "error", 5000);
    } finally {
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
        "Precise interior photography shaped by light, colour and architectural geometry.",
        "Architecture reproduced as structure: proportion, surface and context.",
        "Industrial systems photographed with technical clarity.",
        "Spaces made for people, read through rhythm and atmosphere.",
        "Objects and materials reduced to their essential construction."
      ][index],
      featuredClientIds: index === 0 ? ["client-sminex", "client-svetholl"] : [],
      shotIds: shots.slice(index, index + 5).map((shot) => shot.id)
    }));
    const pitch = {
      id: "demo-pitch-1",
      parentC: "c1",
      slug: "atrium",
      topic: cProfiles[0].topic,
      description: cProfiles[0].description,
      featuredClientIds: [...cProfiles[0].featuredClientIds],
      shotIds: [...cProfiles[0].shotIds],
      published: true,
      allowLireautourRootLink: true,
      allowCRootLink: true,
      createdAt: new Date().toISOString()
    };
    const preview = {
      id: "demo-preview-1",
      publicToken: "demo-protected-token",
      publicUrl: "https://preview.lireautour.ru/demo-protected-token",
      clientName: "Sminex",
        sourceConfigured: true,
      shotIds: shots.slice(0, 6).map((shot) => shot.id),
      published: true,
      revoked: false,
      watermarkLabel: "LIREAUTOURDUMONDE / SMINEX",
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
    if (action === "save-c") return cloneEntity(input);
    if (action === "save-pitch") return { ...state.pitches.find((item) => item.id === input.id), ...cloneEntity(input) };
    if (action === "save-preview") return { ...state.previews.find((item) => item.id === input.id), ...cloneEntity(input), updatedAt: new Date().toISOString() };
    if (action === "create-pitch") {
      const parent = state.cProfiles.find((item) => item.id === input.parentC);
      return { id: `demo-pitch-${Date.now()}`, parentC: input.parentC, slug: input.slug, topic: parent.topic, description: parent.description, featuredClientIds: [...parent.featuredClientIds], shotIds: [...parent.shotIds], published: true, allowLireautourRootLink: true, allowCRootLink: true };
    }
    if (action === "create-preview") return { id: `demo-preview-${Date.now()}`, token: `demo-${Date.now()}`, clientName: input.clientName, sourceConfigured: Boolean(input.folderUrl), shotIds: state.shots.slice(0, 5).map((shot) => shot.id), published: true, revoked: false, watermarkLabel: "LIREAUTOURDUMONDE", allowDownload: false, createdAt: new Date().toISOString(), updatedAt: new Date().toISOString(), expiresAt: new Date(Date.now() + 86400000 * 14).toISOString() };
    if (action === "sync-preview") return { ...draft, lastSyncedAt: new Date().toISOString() };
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
