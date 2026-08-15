(() => {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || "";
  const script = document.currentScript || document.querySelector("script[data-auth-base]");
  const authBase = String(script?.dataset.authBase || ".").replace(/\/$/, "");
  const endpoint = (name) => `${authBase}/${name}.php`;
  let activeLoginController = null;
  let activeLoginMode = "";
  let autoRetryTimer = 0;
  const autoLoginEnabled = Boolean(document.querySelector("[data-passkey-auto]"));

  const scheduleAutoLogin = (delay = 1400) => {
    if (!autoLoginEnabled || autoRetryTimer) return;
    autoRetryTimer = window.setTimeout(() => {
      autoRetryTimer = 0;
      beginLogin(false);
    }, delay);
  };

  const setStatus = (message, tone = "") => {
    document.querySelectorAll("[data-auth-status]").forEach((statusNode) => {
      statusNode.textContent = message;
      statusNode.dataset.tone = tone;
    });
  };

  const b64urlToBuffer = (value) => {
    const base64 = String(value).replace(/-/g, "+").replace(/_/g, "/");
    const padded = base64 + "=".repeat((4 - base64.length % 4) % 4);
    const binary = atob(padded);
    const bytes = new Uint8Array(binary.length);
    for (let index = 0; index < binary.length; index += 1) {
      bytes[index] = binary.charCodeAt(index);
    }
    return bytes.buffer;
  };

  const bufferToB64url = (buffer) => {
    const bytes = new Uint8Array(buffer);
    let binary = "";
    bytes.forEach((byte) => {
      binary += String.fromCharCode(byte);
    });
    return btoa(binary).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/g, "");
  };

  const convertCreateOptions = (options) => {
    options.publicKey.challenge = b64urlToBuffer(options.publicKey.challenge);
    options.publicKey.user.id = b64urlToBuffer(options.publicKey.user.id);
    options.publicKey.excludeCredentials = (options.publicKey.excludeCredentials || []).map((item) => ({
      ...item,
      id: b64urlToBuffer(item.id)
    }));
    return options;
  };

  const convertLoginOptions = (options) => {
    options.publicKey.challenge = b64urlToBuffer(options.publicKey.challenge);
    options.publicKey.allowCredentials = (options.publicKey.allowCredentials || []).map((item) => ({
      ...item,
      id: b64urlToBuffer(item.id)
    }));
    return options;
  };

  const postJson = async (url, payload = {}) => {
    const response = await fetch(url, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": csrf
      },
      credentials: "same-origin",
      body: JSON.stringify(payload)
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.success === false) {
      throw new Error(data.message || "Request failed.");
    }
    return data;
  };

  const webAuthnAvailable = () => Boolean(
    window.PublicKeyCredential &&
    navigator.credentials &&
    navigator.credentials.create &&
    navigator.credentials.get
  );

  const finishLogin = async (credential) => {
    const payload = {
      id: credential.rawId ? bufferToB64url(credential.rawId) : credential.id,
      clientDataJSON: bufferToB64url(credential.response.clientDataJSON),
      authenticatorData: bufferToB64url(credential.response.authenticatorData),
      signature: bufferToB64url(credential.response.signature),
      userHandle: credential.response.userHandle ? bufferToB64url(credential.response.userHandle) : null
    };
    const result = await postJson(endpoint("login-verify"), payload);
    window.location.assign(result.redirect || "./main.php");
  };

  const beginLogin = async (useConditional = false) => {
    if (!webAuthnAvailable()) {
      setStatus("This browser does not support passkeys.", "error");
      return;
    }

    if (activeLoginController) {
      if (useConditional || activeLoginMode === "explicit") {
        return;
      }
      activeLoginController.abort();
      activeLoginController = null;
      activeLoginMode = "";
    }

    const controller = new AbortController();
    activeLoginController = controller;
    activeLoginMode = useConditional ? "conditional" : "explicit";

    let shouldRetry = false;
    try {
      const options = convertLoginOptions(await postJson(endpoint("login-options")));
      const request = { publicKey: options.publicKey };
      request.signal = controller.signal;
      if (useConditional) {
        request.mediation = "conditional";
      }
      const credential = await navigator.credentials.get(request);
      if (credential) {
        await finishLogin(credential);
      } else {
        shouldRetry = true;
      }
    } catch (error) {
      if (error.name === "NotAllowedError" || error.name === "AbortError") {
        if (!controller.signal.aborted) {
          setStatus("Passkey authentication was cancelled.", "");
        }
        shouldRetry = !controller.signal.aborted;
      } else {
        setStatus(error.message || "Passkey authentication failed.", "error");
        shouldRetry = true;
      }
    } finally {
      if (activeLoginController === controller) {
        activeLoginController = null;
        activeLoginMode = "";
      }
      if (shouldRetry) scheduleAutoLogin();
    }
  };

  const beginRegistration = async (form) => {
    if (!webAuthnAvailable()) {
      setStatus("This browser does not support passkeys.", "error");
      return;
    }

    const formData = new FormData(form);
    try {
      setStatus("Waiting for Face ID / Touch ID...", "");
      const options = convertCreateOptions(await postJson(endpoint("register-options"), {
        displayName: String(formData.get("displayName") || ""),
        deviceLabel: String(formData.get("deviceLabel") || "")
      }));
      const credential = await navigator.credentials.create(options);
      const payload = {
        clientDataJSON: bufferToB64url(credential.response.clientDataJSON),
        attestationObject: bufferToB64url(credential.response.attestationObject),
        transports: credential.response.getTransports ? credential.response.getTransports() : []
      };
      const result = await postJson(endpoint("register-verify"), payload);
      window.location.assign(result.redirect ? `${result.redirect}#settings` : "../main.php#settings");
    } catch (error) {
      const message = error.message || "";
      if (/already registered|credentials already registered|registered with the relying party/i.test(message)) {
        setStatus("This passkey is already registered here. If it synced from iPhone through iCloud Keychain, use login on this Mac instead. To add a separate backup, use another passkey provider or a hardware security key.", "error");
        return;
      }
      if (error.name === "NotAllowedError" || error.name === "AbortError") {
        setStatus("Passkey registration was cancelled.", "");
        return;
      }
      setStatus(message || "Passkey registration failed.", "error");
    }
  };

  document.addEventListener("click", (event) => {
    const button = event.target.closest("[data-passkey-login]");
    if (!button) return;
    event.preventDefault();
    beginLogin(false);
  });

  document.addEventListener("submit", (event) => {
    const form = event.target.closest("[data-passkey-register]");
    if (!form) return;
    event.preventDefault();
    beginRegistration(form);
  });

  if (autoLoginEnabled) {
    scheduleAutoLogin(80);
  }

})();
