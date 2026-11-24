/** LibrasHub — central global de acessibilidade. */
(function () {
  "use strict";
  const KEY = "librashub_accessibility_v2";
  const defaults = { theme: "auto", font: 100, contrast: false, filter: "none", readable: false, underline: false, motion: false, cursor: false };
  const colorFilters = {
    none: "Cores originais da página.",
    protanopia: "Reforça a separação entre azul e amarelo para baixa percepção do vermelho.",
    deuteranopia: "Aumenta a distinção entre azul, amarelo e magenta para baixa percepção do verde.",
    tritanopia: "Reforça tons quentes e frios para baixa percepção de azul e amarelo.",
    vivid: "Eleva contraste e saturação sem simular um tipo específico de daltonismo.",
    grayscale: "Remove as cores para conferir se informações continuam distinguíveis sem cor."
  };
  const settingLabels = {
    contrast: "Alto contraste",
    readable: "Leitura fácil",
    underline: "Destaque de links",
    motion: "Redução de animações",
    cursor: "Cursor ampliado"
  };
  let state = load();
  let speaking = false;
  let activeUtterance = null;
  let lastFocusedBeforePanel = null;
  let inertedBackgroundElements = [];
  let fallbackInertRecords = [];
  let landingScrollLockRecord = null;
  const systemDarkThemeQuery = typeof window.matchMedia === "function"
    ? window.matchMedia("(prefers-color-scheme: dark)")
    : null;

  function ensureStylesheet() {
    // Aceita caminho relativo/absoluto e query string (?v=...), evitando CSS duplicado.
    if (document.querySelector('link[href*="static/css/accessibility.css"]')) return;
    const source = document.currentScript?.src || [...document.scripts].find(script => script.src.includes("/static/js/acessibility.js"))?.src;
    if (!source) return;
    const link = document.createElement("link");
    link.rel = "stylesheet";
    link.href = new URL("../css/accessibility.css?v=80", source).href;
    link.dataset.librashubAccessibility = "true";
    document.head.appendChild(link);
  }
  ensureStylesheet();

  function normalizeState(candidate = {}) {
    const normalized = { ...defaults };
    const allowedThemes = new Set(["auto", "light", "dark"]);

    normalized.theme = allowedThemes.has(candidate.theme) ? candidate.theme : defaults.theme;

    const parsedFont = Number(candidate.font);
    normalized.font = Number.isFinite(parsedFont)
      ? Math.min(150, Math.max(80, Math.round(parsedFont / 10) * 10))
      : defaults.font;

    normalized.filter = Object.prototype.hasOwnProperty.call(colorFilters, candidate.filter)
      ? candidate.filter
      : defaults.filter;

    ["contrast", "readable", "underline", "motion", "cursor"].forEach(key => {
      normalized[key] = candidate[key] === true;
    });

    return normalized;
  }

  function loadLegacyPreferences() {
    const legacy = {};
    try {
      const legacyTheme = localStorage.getItem("libras_theme");
      const legacyFont = localStorage.getItem("libras_fontsize");
      const legacyContrast = localStorage.getItem("libras_contrast");

      legacy.theme = ({ claro: "light", escuro: "dark", automatico: "auto" })[legacyTheme];
      legacy.font = ({ pequena: 90, media: 100, grande: 110 })[legacyFont];
      legacy.contrast = legacyContrast === "on";
    } catch (_) {}
    return legacy;
  }

  function load() {
    try {
      const raw = localStorage.getItem(KEY);
      if (raw) return normalizeState(JSON.parse(raw));
      return normalizeState(loadLegacyPreferences());
    } catch (_) {
      return { ...defaults };
    }
  }

  function save() {
    try {
      const normalized = normalizeState(state);
      state = normalized;
      localStorage.setItem(KEY, JSON.stringify(normalized));

      /* Mantém páginas legadas sincronizadas; KEY continua sendo a fonte da verdade. */
      localStorage.setItem(
        "libras_theme",
        ({ light: "claro", dark: "escuro", auto: "automatico" })[normalized.theme] || "automatico"
      );
      localStorage.setItem(
        "libras_fontsize",
        normalized.font <= 90 ? "pequena" : normalized.font >= 110 ? "grande" : "media"
      );
      localStorage.setItem("libras_contrast", normalized.contrast ? "on" : "off");
    } catch (_) {}
  }
  function theme() {
    if (state.theme !== "auto") return state.theme;
    return systemDarkThemeQuery?.matches ? "dark" : "light";
  }
  function icon(name) { return `<i class="fa-solid fa-${name}" aria-hidden="true"></i>`; }
  function action(iconName, label, name, toggle = true) {
    return `<button type="button" class="a11y-action" data-a11y="${name}"${toggle ? ' aria-pressed="false"' : ""}>${icon(iconName)}<span>${label}</span></button>`;
  }
  function apply({ persist = true } = {}) {
    state = normalizeState(state);
    const root = document.documentElement;
    root.dataset.theme = theme();
    root.dataset.colorFilter = state.filter;
    root.dataset.fontLevel = state.font >= 130 ? "max" : (state.font <= 90 ? "min" : "normal");
    root.style.setProperty("--font-scale", state.font / 100);
    ["contrast", "readable", "underline", "motion", "cursor"].forEach(key => root.classList.toggle("a11y-" + key, state[key]));
    root.classList.toggle("high-contrast", state.contrast);
    update();
    if (persist) save();
  }
  function mount() {
    if (document.getElementById("a11yPanel")) return;
    const root = document.documentElement;
    const main = document.querySelector("main,.content,[role=main]");
    if (main && !main.id) main.id = "conteudo-principal";

    // Machado et al. (2009), 100% severity. Matrices operate on linear RGB.
    const matrices = {
      protanopia: "0.152286 1.052583 -0.204868 0 0 0.114503 0.786281 0.099216 0 0 -0.003882 -0.048116 1.051998 0 0 0 0 0 1 0",
      deuteranopia: "0.367322 0.860646 -0.227968 0 0 0.280085 0.672501 0.047413 0 0 -0.011820 0.042940 0.968881 0 0 0 0 0 1 0",
      tritanopia: "1.255528 -0.076749 -0.178779 0 0 -0.078411 0.930809 0.147602 0 0 0.004733 0.691367 0.303900 0 0 0 0 0 1 0"
    };
    const filters = Object.entries(matrices).map(([name, values]) =>
      `<filter id="lh-${name}" color-interpolation-filters="linearRGB"><feColorMatrix type="matrix" values="${values}"/></filter>`
    ).join("");
    document.body.insertAdjacentHTML("afterbegin", `<svg class="a11y-filter-defs" aria-hidden="true" focusable="false" width="0" height="0"><defs>${filters}</defs></svg>`);

    const isLanding = document.body.classList.contains("app-preview");
    const settingsHost = document.querySelector("[data-a11y-settings]");
    /* A landing usa um botão flutuante minimalista para abrir o painel. */
    const hasFloatingControls = isLanding && !settingsHost;
    const skipMarkup = document.querySelector(".skip-link")
      ? ""
      : `<a class="skip-link" href="#${main?.id || "conteudo-principal"}">Pular para o conteúdo</a>`;
    const landingExtras = isLanding
      ? `<section class="a11y-landing" aria-labelledby="a11yBlindTitle"><h2 id="a11yBlindTitle">Navegação para pessoas cegas</h2><p>A página possui estrutura para leitores de tela, foco visível, leitura em voz alta e atalhos de teclado.</p><div class="a11y-landing-actions"><button type="button" class="a11y-action" data-a11y="focusMain">${icon("arrow-down")}<span>Ir ao conteúdo</span></button><button type="button" class="a11y-action" data-a11y="shortcuts" aria-expanded="false" aria-controls="a11yShortcuts">${icon("keyboard")}<span>Ver atalhos</span></button></div><div id="a11yShortcuts" class="a11y-shortcuts" hidden><dl><div><dt><kbd>Alt</kbd> + <kbd>A</kbd></dt><dd>Acessibilidade</dd></div><div><dt><kbd>Alt</kbd> + <kbd>C</kbd></dt><dd>Conteúdo principal</dd></div><div><dt><kbd>Alt</kbd> + <kbd>M</kbd></dt><dd>Menu principal</dd></div><div><dt><kbd>Alt</kbd> + <kbd>V</kbd></dt><dd>Ouvir ou parar leitura</dd></div><div><dt><kbd>Alt</kbd> + <kbd>S</kbd></dt><dd>Suporte</dd></div><div><dt><kbd>Alt</kbd> + <kbd>E</kbd></dt><dd>Entrar</dd></div><div><dt><kbd>Esc</kbd></dt><dd>Fechar painéis</dd></div></dl></div></section>`
      : "";
    let toggle = document.getElementById("a11yToggle");
    const toggleMarkup = hasFloatingControls && !toggle ? `<button id="a11yToggle" class="a11y-toggle" type="button" aria-label="Opções de Acessibilidade" aria-expanded="false" aria-controls="a11yPanel" aria-haspopup="dialog" title="Opções de Acessibilidade"><svg class="a11y-toggle__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M12 0a12 12 0 1 1 0 24 12 12 0 0 1 0-24Zm0 4a1.65 1.65 0 1 0 0 3.3A1.65 1.65 0 0 0 12 4ZM6 8.2a1 1 0 0 0-.5 1.94l4 1v2.2l-1.7 5a1 1 0 1 0 1.9.64L12 14.6l2.3 4.38a1 1 0 0 0 1.9-.64l-1.7-5v-2.2l4-1a1 1 0 0 0-.5-1.94l-4.7 1.03h-2.6L6 8.2Z"/></svg></button>` : "";
    const backdropMarkup = hasFloatingControls ? `<div id="a11yBackdrop" class="a11y-backdrop" hidden aria-hidden="true"></div>` : "";
    document.body.insertAdjacentHTML("afterbegin", `${skipMarkup}${toggleMarkup}${backdropMarkup}<aside id="a11yPanel" class="a11y-panel" role="dialog" aria-modal="${hasFloatingControls ? "true" : "false"}" aria-labelledby="a11yPanelTitle" aria-describedby="a11yPanelDescription" aria-hidden="true"><header><div><strong id="a11yPanelTitle">Acessibilidade</strong><small id="a11yPanelDescription">Personalize sua experiência</small></div><button type="button" data-a11y="close" aria-label="Fechar">${icon("xmark")}</button></header><div class="a11y-font" role="group" aria-label="Tamanho do texto"><button data-a11y="fontDown" aria-label="Diminuir fonte">A−</button><output id="a11yFont">100%</output><button data-a11y="fontUp" aria-label="Aumentar fonte">A+</button></div><div class="a11y-grid">${action("circle-half-stroke", "Tema", "theme", false)}${action("circle", "Contraste", "contrast")}${action("volume-high", "Ler página", "speak")}${action("arrow-pointer", "Ler seleção", "select")}${action("book-open-reader", "Leitura fácil", "readable")}${action("underline", "Destacar links", "underline")}${action("person-walking-arrow-loop-left", "Menos animação", "motion")}${action("arrow-pointer", "Cursor ampliado", "cursor")}</div><div class="a11y-color-filter"><label class="a11y-select">Simulação de daltonismo<select data-a11y="filter" aria-describedby="a11yFilterDescription"><option value="none">Sem filtro</option><option value="protanopia">Protanopia</option><option value="deuteranopia">Deuteranopia</option><option value="tritanopia">Tritanopia</option><option value="vivid">Cores reforçadas</option><option value="grayscale">Visão monocromática</option></select></label><div class="a11y-filter-preview" aria-hidden="true"><span></span><span></span><span></span><span></span></div><p id="a11yFilterDescription" class="a11y-filter-description"></p></div>${landingExtras}<button class="a11y-reset" type="button" data-a11y="reset">${icon("rotate-left")} Restaurar preferências</button><p class="a11y-hint">Atalho: Alt + A</p></aside><div class="a11y-toast" role="status" aria-live="polite" aria-atomic="true"></div><div id="a11yLive" class="a11y-sr-only" role="status" aria-live="polite" aria-atomic="true"></div><div id="a11yCursor" class="a11y-cursor-indicator" aria-hidden="true">${icon("arrow-pointer")}</div>`);
    toggle = document.getElementById("a11yToggle");
    if (settingsHost) {
      const controls = document.getElementById("a11yPanel");
      settingsHost.appendChild(controls);
      controls.setAttribute("role", "region");
      controls.removeAttribute("aria-modal");
      controls.setAttribute("aria-hidden", "false");
    }
    toggle?.setAttribute("aria-keyshortcuts", "Alt+A");
    document.querySelector('[data-a11y="speak"]')?.setAttribute("aria-keyshortcuts", "Alt+V");
    toggle?.addEventListener("click", panel);
    document.addEventListener("click", click);
    document.querySelector('[data-a11y="filter"]').addEventListener("change", event => { state.filter = event.target.value; apply(); note(event.target.options[event.target.selectedIndex].text + " ativado"); });
    document.addEventListener("keydown", keyboard);
    let selectionTimer;
    const readSelection = () => {
      if (!root.classList.contains("a11y-select-mode") || activeUtterance) return;
      const text = selectedPageText();
      if (text) speak(text, true);
    };
    document.addEventListener("pointerup", event => {
      if (!event.target.closest?.(".a11y-panel,.a11y-toggle")) readSelection();
    });
    document.addEventListener("selectionchange", () => {
      clearTimeout(selectionTimer);
      if (root.classList.contains("a11y-select-mode")) selectionTimer = setTimeout(readSelection, 450);
    });
    document.addEventListener("pointermove", event => { const cursor = document.getElementById("a11yCursor"); if (cursor) cursor.style.transform = `translate3d(${event.clientX}px,${event.clientY}px,0)`; }, { passive: true });
    if (hasFloatingControls) {
      document.addEventListener("pointerdown", handleOutsidePointerDown, true);
    }
    apply();
    document.dispatchEvent(new CustomEvent("librashub:a11yready", { detail: { state: { ...state } } }));
  }
  function click(event) {
    const button = event.target.closest("[data-a11y]"); if (!button) return;
    const actionName = button.dataset.a11y;
    if (actionName === "close") close({ restoreFocus: true });
    else if (actionName === "fontDown") { state.font = Math.max(80, state.font - 10); apply(); note(`Fonte em ${state.font}%`); }
    else if (actionName === "fontUp") { state.font = Math.min(150, state.font + 10); apply(); note(`Fonte em ${state.font}%`); }
    else if (actionName === "theme") {
      state.theme = theme() === "dark" ? "light" : "dark";
      apply();
      note(`Tema ${theme() === "dark" ? "escuro" : "claro"} ativado`);
    }
    else if (["contrast", "readable", "underline", "motion", "cursor"].includes(actionName)) {
      state[actionName] = !state[actionName];
      apply();
      const label = settingLabels[actionName] || "Opção de acessibilidade";
      note(`${label} ${state[actionName] ? "ativado" : "desativado"}`);
    }
    else if (actionName === "speak") { activeUtterance ? stopSpeech() : speak((document.querySelector("main,[role=main],.content") || document.body).innerText); }
    else if (actionName === "select") {
      if (!speechAvailable()) { note("Leitura em voz alta indisponível neste navegador"); return; }
      const root = document.documentElement;
      if (root.classList.contains("a11y-select-mode")) {
        stopSpeech(false);
        note("Leitura por seleção desativada");
        return;
      }
      const text = selectedPageText();
      if (text) { speak(text, true); return; }
      root.classList.add("a11y-select-mode");
      if (document.getElementById("a11yBackdrop")) close({restoreFocus: true});
      update();
      note("Selecione um trecho do conteúdo para ouvir");
    }
    else if (actionName === "focusMain") { closePanelThen(() => focusTarget(document.querySelector("main"))); }
    else if (actionName === "shortcuts") { toggleShortcuts(button); }
    else if (actionName === "reset") { state = { ...defaults }; stopSpeech(false); apply(); note("Preferências restauradas"); }
  }
  function keyboard(event) {
    if (event.key === "Escape") {
      const item = document.getElementById("a11yPanel");
      if (item && document.getElementById("a11yBackdrop") && item.getAttribute("aria-hidden") === "false") {
        event.preventDefault();
        close({ restoreFocus: true });
      }
      return;
    }

    if (event.key === "Tab" && trapPanelFocus(event)) return;

    if (!event.altKey || event.ctrlKey || event.metaKey) return;
    const key = event.key.toLowerCase();
    if (key === "a" && document.getElementById("a11yToggle")) { event.preventDefault(); panel(); return; }
    if (key === "v") { event.preventDefault(); activeUtterance ? stopSpeech() : speak((document.querySelector("main,[role=main],.content") || document.body).innerText); return; }
    if (!document.body.classList.contains("app-preview")) return;
    const shortcuts = {
      c: () => closePanelThen(() => focusTarget(document.querySelector("main"))),
      m: () => closePanelThen(focusNavigation),
      s: () => closePanelThen(() => focusTarget(document.getElementById("suporte"))),
      e: () => { window.location.href = "templates/Login.php"; }
    };
    if (!shortcuts[key]) return;
    event.preventDefault();
    shortcuts[key]();
  }
  function focusTarget(target) {
    if (!target) return;
    if (!target.hasAttribute("tabindex")) target.setAttribute("tabindex", "-1");
    target.scrollIntoView({ behavior: state.motion ? "auto" : "smooth", block: "start" });
    target.focus({ preventScroll: true });
  }

  function closePanelThen(run) {
    if (typeof run !== "function") return;
    const item = document.getElementById("a11yPanel");
    const isOpen = item?.getAttribute("aria-hidden") === "false";
    if (!isOpen) {
      run();
      return;
    }

    // Libera o conteúdo que estava inert antes de mover o foco para fora do diálogo.
    close({ restoreFocus: false });
    requestAnimationFrame(() => requestAnimationFrame(run));
  }
  function focusNavigation() {
    const hamburger = document.getElementById("hamburger");
    const compactNavigation = hamburger && getComputedStyle(hamburger).display !== "none";
    if (compactNavigation) {
      if (hamburger.getAttribute("aria-expanded") !== "true") hamburger.click();
      hamburger.focus();
      return;
    }
    focusTarget(document.querySelector(".site-nav"));
  }
  function toggleShortcuts(button) {
    const shortcuts = document.getElementById("a11yShortcuts");
    if (!shortcuts) return;
    const open = shortcuts.hidden;
    shortcuts.hidden = !open;
    button.setAttribute("aria-expanded", String(open));
    note(open ? "Atalhos exibidos" : "Atalhos ocultados");
  }

  function getPanelFocusableElements(item) {
    if (!item) return [];
    return [...item.querySelectorAll(
      'button:not([disabled]),select:not([disabled]),input:not([disabled]),textarea:not([disabled]),a[href],[tabindex]:not([tabindex="-1"])'
    )].filter(element => {
      if (!(element instanceof HTMLElement)) return false;
      if (element.hidden || element.getAttribute("aria-hidden") === "true") return false;
      return element.getClientRects().length > 0;
    });
  }

  function trapPanelFocus(event) {
    const item = document.getElementById("a11yPanel");
    if (!item || item.getAttribute("aria-hidden") !== "false") return false;
    if (item.getAttribute("aria-modal") !== "true") return false;

    const controls = getPanelFocusableElements(item);
    if (!controls.length) {
      event.preventDefault();
      item.setAttribute("tabindex", "-1");
      item.focus();
      return true;
    }

    const first = controls[0];
    const last = controls[controls.length - 1];
    const active = document.activeElement;

    if (event.shiftKey && (active === first || !item.contains(active))) {
      event.preventDefault();
      last.focus();
      return true;
    }

    if (!event.shiftKey && (active === last || !item.contains(active))) {
      event.preventDefault();
      first.focus();
      return true;
    }

    return false;
  }
  function getLandingModalBackgroundTargets() {
    return [...document.body.children].filter(element =>
      element instanceof HTMLElement &&
      !element.matches("script,style,link,.a11y-panel,.a11y-toggle,.a11y-backdrop,.a11y-toast,.a11y-cursor-indicator,#a11yLive")
    );
  }

  function setFallbackInert(targets, disabled) {
    const focusableSelector = [
      'a[href]',
      'button:not([disabled])',
      'input:not([disabled])',
      'select:not([disabled])',
      'textarea:not([disabled])',
      '[tabindex]'
    ].join(',');

    if (disabled) {
      fallbackInertRecords = targets.map(element => {
        const focusables = [...element.querySelectorAll(focusableSelector)]
          .filter(control => control instanceof HTMLElement)
          .map(control => ({
            element: control,
            tabindex: control.getAttribute("tabindex")
          }));

        const record = {
          element,
          ariaHidden: element.getAttribute("aria-hidden"),
          focusables
        };

        element.setAttribute("aria-hidden", "true");
        focusables.forEach(({ element: control }) => {
          control.setAttribute("tabindex", "-1");
        });

        return record;
      });
      return;
    }

    fallbackInertRecords.forEach(record => {
      const { element, ariaHidden, focusables } = record;
      if (element.isConnected) {
        if (ariaHidden === null) element.removeAttribute("aria-hidden");
        else element.setAttribute("aria-hidden", ariaHidden);
      }

      focusables.forEach(({ element: control, tabindex }) => {
        if (!control.isConnected) return;
        if (tabindex === null) control.removeAttribute("tabindex");
        else control.setAttribute("tabindex", tabindex);
      });
    });

    fallbackInertRecords = [];
  }

  function restoreInlineStyle(element, property, value) {
    if (!element) return;
    if (value) element.style.setProperty(property, value);
    else element.style.removeProperty(property);
  }

  function setLandingScrollLocked(locked) {
    if (!document.getElementById("a11yBackdrop")) return;

    const root = document.documentElement;
    const body = document.body;

    if (locked) {
      if (landingScrollLockRecord) return;

      const scrollY = window.scrollY || window.pageYOffset || 0;
      const scrollbarGap = Math.max(0, window.innerWidth - root.clientWidth);
      const computedPaddingRight = parseFloat(getComputedStyle(body).paddingRight) || 0;

      landingScrollLockRecord = {
        scrollY,
        rootOverflow: root.style.getPropertyValue("overflow"),
        rootOverscroll: root.style.getPropertyValue("overscroll-behavior"),
        bodyPosition: body.style.getPropertyValue("position"),
        bodyTop: body.style.getPropertyValue("top"),
        bodyLeft: body.style.getPropertyValue("left"),
        bodyRight: body.style.getPropertyValue("right"),
        bodyWidth: body.style.getPropertyValue("width"),
        bodyOverflow: body.style.getPropertyValue("overflow"),
        bodyOverscroll: body.style.getPropertyValue("overscroll-behavior"),
        bodyPaddingRight: body.style.getPropertyValue("padding-right")
      };

      root.classList.add("a11y-scroll-locked");
      root.style.setProperty("overflow", "hidden");
      root.style.setProperty("overscroll-behavior", "none");

      body.style.setProperty("position", "fixed");
      body.style.setProperty("top", `${-scrollY}px`);
      body.style.setProperty("left", "0");
      body.style.setProperty("right", "0");
      body.style.setProperty("width", "100%");
      body.style.setProperty("overflow", "hidden");
      body.style.setProperty("overscroll-behavior", "none");

      if (scrollbarGap > 0) {
        body.style.setProperty("padding-right", `${computedPaddingRight + scrollbarGap}px`);
      }
      return;
    }

    if (!landingScrollLockRecord) return;

    const record = landingScrollLockRecord;
    landingScrollLockRecord = null;

    root.classList.remove("a11y-scroll-locked");
    restoreInlineStyle(root, "overflow", record.rootOverflow);
    restoreInlineStyle(root, "overscroll-behavior", record.rootOverscroll);
    restoreInlineStyle(body, "position", record.bodyPosition);
    restoreInlineStyle(body, "top", record.bodyTop);
    restoreInlineStyle(body, "left", record.bodyLeft);
    restoreInlineStyle(body, "right", record.bodyRight);
    restoreInlineStyle(body, "width", record.bodyWidth);
    restoreInlineStyle(body, "overflow", record.bodyOverflow);
    restoreInlineStyle(body, "overscroll-behavior", record.bodyOverscroll);
    restoreInlineStyle(body, "padding-right", record.bodyPaddingRight);

    window.scrollTo(0, record.scrollY);
  }

  function setLandingBackgroundInert(disabled) {
    if (!document.getElementById("a11yBackdrop")) return;

    const targets = getLandingModalBackgroundTargets();
    const supportsNativeInert = "inert" in HTMLElement.prototype;

    document.body.classList.toggle("a11y-dialog-open", disabled);
    setLandingScrollLocked(disabled);

    if (!supportsNativeInert) {
      setFallbackInert(targets, disabled);
      return;
    }

    if (disabled) {
      inertedBackgroundElements = targets.filter(element => !element.inert);
      targets.forEach(element => { element.inert = true; });
      return;
    }

    inertedBackgroundElements.forEach(element => {
      if (element.isConnected) element.inert = false;
    });
    inertedBackgroundElements = [];
  }

  function setBackdropVisible(visible) {
    const backdrop = document.getElementById("a11yBackdrop");
    if (!backdrop) return;
    backdrop.hidden = !visible;
  }

  function handleOutsidePointerDown(event) {
    const item = document.getElementById("a11yPanel");
    const toggle = document.getElementById("a11yToggle");
    if (!document.getElementById("a11yBackdrop") || !item) return;
    if (item.getAttribute("aria-hidden") === "true") return;
    if (item.contains(event.target) || toggle?.contains(event.target)) return;

    /* Impede que o clique que fecha o modal também acione algo no fundo. */
    if (event.cancelable) event.preventDefault();
    event.stopPropagation();
    close({ restoreFocus: true, restoreTo: "toggle" });
  }

  function announce(message) {
    const live = document.getElementById("a11yLive");
    if (!live) return;
    live.textContent = "";
    requestAnimationFrame(() => {
      live.textContent = message;
    });
  }

  function openPanel() {
    const item = document.getElementById("a11yPanel");
    const toggle = document.getElementById("a11yToggle");
    if (!item || item.getAttribute("aria-hidden") === "false") return;

    lastFocusedBeforePanel = document.activeElement instanceof HTMLElement
      ? document.activeElement
      : null;

    setLandingBackgroundInert(true);
    setBackdropVisible(true);
    item.setAttribute("aria-hidden", "false");
    item.classList.add("open");
    toggle?.setAttribute("aria-expanded", "true");
    toggle?.setAttribute("aria-label", "Fechar opções de Acessibilidade");
    announce("Painel de opções de acessibilidade aberto.");

    const firstControl = getPanelFocusableElements(item)[0];
    firstControl?.focus();
  }
  function close({ restoreFocus = false, restoreTo = "previous" } = {}) {
    const item = document.getElementById("a11yPanel");
    const toggle = document.getElementById("a11yToggle");
    if (!item || item.getAttribute("aria-hidden") === "true") return;

    item.setAttribute("aria-hidden", "true");
    item.classList.remove("open");
    setBackdropVisible(false);
    setLandingBackgroundInert(false);
    toggle?.setAttribute("aria-expanded", "false");
    toggle?.setAttribute("aria-label", "Opções de Acessibilidade");
    announce("Painel de opções de acessibilidade fechado.");

    if (restoreFocus) {
      const focusTarget = restoreTo === "toggle"
        ? toggle
        : (lastFocusedBeforePanel?.isConnected ? lastFocusedBeforePanel : toggle);

      /* Aguarda a restauração do fundo/scroll antes de devolver o foco. */
      requestAnimationFrame(() => {
        if (!focusTarget?.isConnected) return;
        try {
          focusTarget.focus({ preventScroll: true });
        } catch (_) {
          focusTarget.focus();
        }
      });
    }
    lastFocusedBeforePanel = null;
  }
  function panel() {
    const item = document.getElementById("a11yPanel");
    if (!item) return;
    const isClosed = item.getAttribute("aria-hidden") === "true";
    isClosed ? openPanel() : close({ restoreFocus: true });
  }
  function selectedPageText() {
    const selection = window.getSelection();
    if (!selection || selection.isCollapsed || !selection.rangeCount) return "";
    const node = selection.getRangeAt(0).commonAncestorContainer;
    const element = node.nodeType === 1 ? node : node.parentElement;
    return element?.closest(".a11y-panel,.a11y-toggle") ? "" : selection.toString().trim();
  }
  function speechAvailable() {
    return Boolean(window.speechSynthesis) && typeof window.SpeechSynthesisUtterance === "function";
  }
  function stopSpeech(showNote = true) { activeUtterance = null; if ("speechSynthesis" in window) speechSynthesis.cancel(); speaking = false; document.documentElement.classList.remove("a11y-select-mode"); update(); if (showNote) note("Leitura interrompida"); }
  function speak(text, selectionMode = false) {
    if (!speechAvailable()) {
      note("Leitura em voz alta indisponível neste navegador");
      return;
    }
    const content = String(text || "").replace(/\s+/g, " ").trim();
    if (!content) { note("Nenhum texto disponível para leitura"); return; }

    stopSpeech(false);
    if (selectionMode) document.documentElement.classList.add("a11y-select-mode");
    const chunks = content.match(/.{1,200}(?:\s|$)|\S{1,200}/g) || [];
    const synth = window.speechSynthesis;
    if (synth.paused) synth.resume();
    const voice = synth.getVoices().find(item => /^pt[-_]BR$/i.test(item.lang))
      || synth.getVoices().find(item => /^pt/i.test(item.lang));

    const next = (index) => {
      const utterance = new SpeechSynthesisUtterance(chunks[index].trim());
      activeUtterance = utterance;
      utterance.lang = "pt-BR";
      utterance.rate = .95;
      if (voice) utterance.voice = voice;
      utterance.onstart = () => {
        if (activeUtterance !== utterance) return;
        speaking = true;
        update();
        if (index === 0) note("Leitura iniciada");
      };
      utterance.onend = () => {
        if (activeUtterance !== utterance) return;
        if (index + 1 < chunks.length) { next(index + 1); return; }
        stopSpeech(false);
        note("Leitura concluída");
      };
      utterance.onerror = () => {
        if (activeUtterance !== utterance) return;
        stopSpeech(false);
        note("O navegador não conseguiu reproduzir a leitura");
      };
      try { synth.speak(utterance); }
      catch (error) { utterance.onerror(error); }
    };
    next(0);
  }
  function note(message) { const toast = document.querySelector(".a11y-toast"); if (!toast) return; toast.textContent = message; toast.classList.add("show"); clearTimeout(toast._timer); toast._timer = setTimeout(() => toast.classList.remove("show"), 2500); }
  function update() { if (!document.body) return; ["contrast", "readable", "underline", "motion", "cursor"].forEach(key => { const button = document.querySelector(`[data-a11y="${key}"]`); if (button) button.setAttribute("aria-pressed", String(state[key])); }); const speech = document.querySelector('[data-a11y="speak"]'); if (speech) speech.setAttribute("aria-pressed", String(speaking)); const selection = document.querySelector('[data-a11y="select"]'); if (selection) selection.setAttribute("aria-pressed", String(document.documentElement.classList.contains("a11y-select-mode"))); const size = document.getElementById("a11yFont"); if (size) size.textContent = state.font + "%"; const filter = document.querySelector('[data-a11y="filter"]'); if (filter) filter.value = state.filter; const description = document.getElementById("a11yFilterDescription"); if (description) description.textContent = colorFilters[state.filter] || colorFilters.none; }

  window.LibrasA11y = { apply, setTheme: value => { state.theme = { claro: "light", escuro: "dark", automatico: "auto" }[value] || value; apply(); }, setFontSize: value => { state.font = { pequena: 90, media: 100, grande: 115 }[value] || Number(value) || 100; apply(); }, setContrast: value => { state.contrast = value === "on" || value === true; apply(); }, setPreference: (key,value) => { if (Object.prototype.hasOwnProperty.call(defaults,key)) { state[key]=value; apply(); } }, getState: () => ({...state}), getTheme: () => state.theme, getFontSize: () => state.font, getContrast: () => state.contrast };
  function syncPreferencesFromStorage(event) {
    if (event.storageArea !== localStorage || event.key !== KEY || !event.newValue) return;

    try {
      const incoming = normalizeState(JSON.parse(event.newValue));
      if (JSON.stringify(incoming) === JSON.stringify(state)) return;
      state = incoming;
      apply({ persist: false });
      note("Preferências de acessibilidade sincronizadas");
      document.dispatchEvent(new CustomEvent("librashub:a11ychange", {
        detail: { source: "storage", state: { ...state } }
      }));
    } catch (_) {}
  }

  window.addEventListener("storage", syncPreferencesFromStorage);

  function handleSystemThemeChange(event) {
    if (state.theme !== "auto") return;

    apply({ persist: false });
    const resolvedTheme = event?.matches ? "escuro" : "claro";
    note(`Tema automático atualizado para ${resolvedTheme}`);

    document.dispatchEvent(new CustomEvent("librashub:a11ychange", {
      detail: {
        source: "system-theme",
        state: { ...state },
        resolvedTheme: theme()
      }
    }));
  }

  if (systemDarkThemeQuery) {
    if (typeof systemDarkThemeQuery.addEventListener === "function") {
      systemDarkThemeQuery.addEventListener("change", handleSystemThemeChange);
    } else if (typeof systemDarkThemeQuery.addListener === "function") {
      /* Compatibilidade com Safari antigo. */
      systemDarkThemeQuery.addListener(handleSystemThemeChange);
    }
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", mount); else mount();
})();
