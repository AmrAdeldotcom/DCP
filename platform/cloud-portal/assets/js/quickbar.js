/* ============================================================
   DiGiPL-DS — components/quickbar/quickbar.js
   شريط الأدوات السريع (الترس ⚙) على مستوى كل التطبيق:
     Search (Finder ⌘K) · Theme (Light/Dark) · Language (AR/EN)
     · Full screen · Network FX On/Off · Back to top
     · روابط صفحات DCP (docs/playground/login/admin/front).
   يعمل بأي صفحة وبدون أي مكتبة. يعتمد على core/digipl-i18n.js
   إن وُجد للنصوص، وإلا يعمل بنسخة احتياطية مصغّرة.
   ============================================================ */
(function () {
  "use strict";

  /* ---------- نص احتياطي (إن لم يُحمَّل i18n) ---------- */
  var L = {
    en: { tools: "Tools", search: "Search pages", theme: "Theme", light: "Light", dark: "Dark",
      lang: "Language", langst: "English", fs: "Full screen", fx: "Network FX", on: "On", off: "Off",
      top: "Back to top", pages: "DCP pages", docs: "DCP documentation", playground: "Platform overview",
      login: "Sign in", dash: "Dashboard", front: "Contact" },
    ar: { tools: "أدوات", search: "بحث الصفحات", theme: "المظهر", light: "فاتح", dark: "داكن",
      lang: "اللغة", langst: "العربية", fs: "ملء الشاشة", fx: "شبكة FX", on: "يعمل", off: "متوقف",
      top: "أعلى الصفحة", pages: "صفحات DCP", docs: "توثيق DCP", playground: "نظرة عامة",
      login: "تسجيل الدخول", dash: "لوحة التحكم", front: "تواصل معنا" }
  };
  var LANG_KEY = "digipl-lang";
  function langCode() { try { var v=(document.documentElement.getAttribute("lang") || localStorage.getItem(LANG_KEY) || "en").toLowerCase(); return ["en","ar","de","es","fr","ja","nl","pt","zh"].indexOf(v)>=0?v:"en"; } catch (e) { return "en"; } }
  function tr(key) {
    var code = langCode();
    if (window.DiGiPL && window.DiGiPL.i18n) {
      var v = window.DiGiPL.i18n.t("qb." + key);
      if (v !== "qb." + key && v) return v;
    }
    return (L[code] && L[code][key]) || L.en[key] || key;
  }

  var ICONS = {
    search: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>',
    sun: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>',
    moon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>',
    globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>',
    fs: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/></svg>',
    fx: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="5" cy="6" r="2"/><circle cx="19" cy="5" r="2"/><circle cx="12" cy="19" r="2"/><circle cx="17" cy="13" r="2"/><path d="M6.6 7.4L15 17M17.1 6.8l-1.9 4.9M12 17.2l-3.9-4.4"/></svg>',
    top: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg>',
    gear: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09a1.7 1.7 0 0 0-1-1.55 1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.7 1.7 0 0 0 .34-1.87 1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09a1.7 1.7 0 0 0 1.55-1 1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.7 1.7 0 0 0 1.87.34h0a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.55h0a1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.7 1.7 0 0 0-.34 1.87v0a1.7 1.7 0 0 0 1.55 1H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 0-1.55 1z"/></svg>',
    close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    link: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M7 17L17 7M9 7h8v8"/></svg>'
  };

  /* ---------- Finder (⌘K) — بحث صفحات DCP ---------- */
  function realHref(href) {
    if (/^(https?:|#|mailto:)/.test(href)) return href;
    var inPages = /\/pages\//.test(location.pathname);
    return href.indexOf("pages/") === 0 ? (inPages ? "../../" + href : href) : href;
  }
  var LINKS = [
    ["DCP Home", "/"], ["About", "/about"], ["Features", "/#features"],
    ["Security", "/security"], ["Developers", "/developers"], ["Documentation", "/docs"],
    ["Overview", "/overview"], ["Contact", "/contact"], ["Sign in", "/login"],
    ["Dashboard", "/dashboard"], ["Devices", "/dashboard/devices"],
    ["Operations", "/dashboard/operations"], ["Admin", "/admin"]
  ].map(function (l) { return { label: l[0], href: realHref(l[1]) }; });

  var finderEl = null;
  function buildFinder() {
    if (finderEl) return finderEl;
    finderEl = document.createElement("div");
    finderEl.className = "digipl-finder";
    finderEl.setAttribute("role", "dialog");
    finderEl.setAttribute("aria-modal", "true");
    finderEl.innerHTML =
      '<div class="digipl-finder__overlay" data-finder-close></div>' +
      '<div class="digipl-finder__box">' +
      '<div class="digipl-finder__input">' + ICONS.search +
      '<input type="text" placeholder="' + tr("search") + '…" aria-label="' + tr("search") + '" data-finder-q />' +
      '<button type="button" class="digipl-qb-search" data-finder-close aria-label="Close">' + ICONS.close + "</button></div>" +
      '<div class="digipl-finder__list" data-finder-list></div></div>';
    document.body.appendChild(finderEl);
    var listEl = finderEl.querySelector("[data-finder-list]");
    var qEl = finderEl.querySelector("[data-finder-q]");
    function render() {
      var q = (qEl.value || "").trim().toLowerCase();
      listEl.innerHTML = "";
      var rows = LINKS.filter(function (o) {
        return !q || o.label.toLowerCase().indexOf(q) !== -1 || o.href.toLowerCase().indexOf(q) !== -1;
      });
      if (!rows.length) {
        var e = document.createElement("div");
        e.className = "digipl-finder__empty";
        e.textContent = "No results";
        listEl.appendChild(e);
        return;
      }
      rows.forEach(function (o) {
        var a = document.createElement("a");
        a.className = "digipl-finder__link";
        a.href = o.href;
        var sp = document.createElement("span");
        sp.textContent = o.label;
        var go = document.createElement("span");
        go.className = "digipl-finder__go";
        go.textContent = "↵";
        a.appendChild(sp); a.appendChild(go);
        listEl.appendChild(a);
      });
    }
    qEl.addEventListener("input", render);
    finderEl.querySelectorAll("[data-finder-close]").forEach(function (b) { b.addEventListener("click", closeFinder); });
    render();
    return finderEl;
  }
  function openFinder() {
    buildFinder();
    finderEl.classList.add("is-open");
    setTimeout(function () { finderEl.querySelector("[data-finder-q]").focus(); }, 30);
  }
  function closeFinder() { if (finderEl) finderEl.classList.remove("is-open"); }
  function toggleFinder() {
    if (finderEl && finderEl.classList.contains("is-open")) closeFinder(); else openFinder();
  }

  /* ---------- Theme + Language ---------- */
  function themeDark() { return (document.documentElement.getAttribute("data-theme") || "light") === "dark"; }
  function setTheme(mode) {
    document.documentElement.setAttribute("data-theme", mode);
    try { localStorage.setItem("digipl-theme", mode); } catch (e) {}
    document.querySelectorAll("[data-digipl-theme-label]").forEach(function (el) {
      el.textContent = tr(mode === "dark" ? "dark" : "light");
    });
    try { window.dispatchEvent(new window.CustomEvent("digipl:theme", { detail: { theme: mode } })); } catch (e) {}
    refresh();
  }
  function toggleTheme() { setTheme(themeDark() ? "light" : "dark"); }
  function paintLang(code) {
    code = String(code || "en").toLowerCase();
    if (["en","ar","de","es","fr","ja","nl","pt","zh"].indexOf(code) < 0) code = "en";
    var d = code === "ar" ? "rtl" : "ltr";
    try { localStorage.setItem(LANG_KEY, code); localStorage.setItem("digipl-dir", d); } catch (e) {}
    var html = document.documentElement;
    try {
      html.lang = code;
      html.dir = d;
      html.setAttribute("lang", code);
      html.setAttribute("dir", d);
      html.style.direction = d;
      if (document.body) {
        document.body.dir = d;
        document.body.setAttribute("dir", d);
      }
    } catch (e) {}
    return d;
  }
  function setLang(code) {
    code = String(code || "en").toLowerCase();
    if (["en","ar","de","es","fr","ja","nl","pt","zh"].indexOf(code) < 0) code = "en";
    // persist lang + dir then reload — live-swap misses hardcoded strings,
    // a reload re-runs the head init + i18n.init so every translation applies.
    paintLang(code);
    try { if (window.DiGiPL && window.DiGiPL.i18n && window.DiGiPL.i18n.set) window.DiGiPL.i18n.set(code); } catch (e) {}
    try { var u=new URL(location.href); u.searchParams.set("lang",code); location.assign(u.toString()); } catch (e) { location.reload(); }
  }
  function toggleLang() { var codes=["en","ar","de","es","fr","ja","nl","pt","zh"]; var i=codes.indexOf(langCode()); setLang(codes[(i+1+codes.length)%codes.length]); }

  /* ---------- لوحة الترس ---------- */
  var quickEl = null;
  function stateSpan() {
    var s = document.createElement("small");
    s.className = "qk-state";
    return s;
  }
  function icoWrap(html) {
    var ic = document.createElement("span");
    ic.className = "qk-ico";
    ic.innerHTML = html;
    return ic;
  }
  function rowBtn(attrs, icon, labelKey) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "digipl-quick__item";
    Object.keys(attrs).forEach(function (k) { b.setAttribute(k, attrs[k]); });
    b.appendChild(icoWrap(icon));
    var tx = document.createElement("span");
    tx.className = "qk-tx";
    tx.setAttribute("data-i18n", "qb." + labelKey);
    tx.textContent = tr(labelKey);
    b.appendChild(tx);
    return b;
  }

  function fxStateLabel(running) {
    if (!quickEl) return;
    var el = quickEl.querySelector("[data-qk-fx-state]");
    if (el) {
      el.textContent = running ? tr("on") : tr("off");
      var d = el.querySelector(".qk-dot");
      if (d) d.classList.toggle("is-on", !!running);
    }
  }
  window.digiplFxState = fxStateLabel;

  function refresh() {
    if (!quickEl) return;
    var t = themeDark() ? "dark" : "light";
    quickEl.querySelectorAll(".qk-tx").forEach(function (x) {
      var k = x.getAttribute("data-i18n");
      if (k) { var v = tr(k.replace("qb.", "")); x.textContent = v; }
    });
    quickEl.querySelectorAll(".qk-label").forEach(function (x) {
      var k = x.getAttribute("data-i18n");
      if (k) x.textContent = tr(k.replace("qb.", ""));
    });
    var th = quickEl.querySelector("[data-qk-theme-ico]");
    if (th) th.innerHTML = t === "dark" ? ICONS.sun : ICONS.moon;
    var ths = quickEl.querySelector("[data-qk-theme-state]");
    if (ths) ths.textContent = tr(t);
    var lgs = quickEl.querySelector("[data-qk-lang-state]");
    var langNames={en:"English",ar:"العربية",de:"Deutsch",es:"Español",fr:"Français",ja:"日本語",nl:"Nederlands",pt:"Português",zh:"中文"};
    if (lgs) lgs.textContent = langNames[langCode()] || "English";
    var running = window.DiGiPL && window.DiGiPL.fx && window.DiGiPL.fx.state && window.DiGiPL.fx.state();
    fxStateLabel(!!running);
  }

  function buildQuick() {
    if (quickEl) return quickEl;
    quickEl = document.createElement("div");
    quickEl.className = "digipl-quick";

    var panel = document.createElement("div");
    panel.className = "digipl-quick__panel";
    panel.setAttribute("role", "menu");

    function label(key) {
      var l = document.createElement("div");
      l.className = "qk-label";
      l.setAttribute("data-i18n", "qb." + key);
      l.textContent = tr(key);
      return l;
    }
    function txtSpan(key) {
      var s = document.createElement("span");
      s.className = "qk-tx";
      s.setAttribute("data-i18n", "qb." + key);
      s.textContent = tr(key);
      return s;
    }

    panel.appendChild(label("tools"));
    var rSearch = rowBtn({ "data-qk": "search" }, ICONS.search, "search");
    panel.appendChild(rSearch);

    var rTheme = document.createElement("button");
    rTheme.type = "button"; rTheme.className = "digipl-quick__item"; rTheme.setAttribute("data-qk", "theme");
    var thIco = icoWrap(""); thIco.setAttribute("data-qk-theme-ico", "");
    rTheme.appendChild(thIco);
    rTheme.appendChild(txtSpan("theme"));
    var thState = stateSpan(); thState.setAttribute("data-qk-theme-state", "");
    rTheme.appendChild(thState);
    panel.appendChild(rTheme);

    var rLang = rowBtn({ "data-qk": "lang" }, ICONS.globe, "lang");
    var lgState = stateSpan(); lgState.setAttribute("data-qk-lang-state", "");
    rLang.appendChild(lgState);
    panel.appendChild(rLang);

    var sep1 = document.createElement("div"); sep1.className = "qk-sep"; panel.appendChild(sep1);

    var rFs = rowBtn({ "data-qk": "fs" }, ICONS.fs, "fs");
    panel.appendChild(rFs);

    var rFx = rowBtn({ "data-qk": "fx" }, ICONS.fx, "fx");
    var fxState = stateSpan();
    fxState.setAttribute("data-qk-fx-state", "");
    var dot = document.createElement("span"); dot.className = "qk-dot";
    fxState.appendChild(dot);
    fxState.appendChild(document.createTextNode(" "));
    rFx.appendChild(fxState);
    panel.appendChild(rFx);

    var rTop = rowBtn({ "data-qk": "top" }, ICONS.top, "top");
    panel.appendChild(rTop);

    var sep2 = document.createElement("div"); sep2.className = "qk-sep"; panel.appendChild(sep2);
    panel.appendChild(label("pages"));

    var pages = [
      ["docs", "/docs"], ["playground", "/overview"],
      ["login", "/login"], ["dash", "/dashboard"],
      ["front", "/contact"]
    ];
    pages.forEach(function (pg) {
      var a = document.createElement("a");
      a.className = "digipl-quick__link";
      a.href = realHref(pg[1]);
      a.appendChild(icoWrap(ICONS.link));
      a.appendChild(txtSpan(pg[0]));
      a.addEventListener("click", closePanel);
      panel.appendChild(a);
    });

    quickEl.appendChild(panel);

    var gear = document.createElement("button");
    gear.type = "button";
    gear.className = "digipl-quick__gear";
    gear.setAttribute("data-qb-gear", "");
    gear.setAttribute("aria-label", "Quick tools · أدوات سريعة");
    gear.innerHTML = ICONS.gear;
    gear.addEventListener("click", function (e) {
      e.stopPropagation();
      quickEl.classList.toggle("is-open");
      if (quickEl.classList.contains("is-open")) refresh();
    });
    quickEl.appendChild(gear);

    quickEl.querySelectorAll("[data-qk]").forEach(function (b) {
      b.addEventListener("click", function () {
        var act = b.getAttribute("data-qk");
        if (act === "search") { toggleFinder(); }
        else if (act === "theme") { toggleTheme(); }
        else if (act === "lang") { toggleLang(); }
        else if (act === "page") { closePanel(); }
        else if (act === "fs") {
          closePanel();
          if (document.fullscreenElement) { if (document.exitFullscreen) document.exitFullscreen(); }
          else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
        } else if (act === "fx") {
          closePanel();
          if (window.DiGiPL && window.DiGiPL.fx) {
            if (window.DiGiPL.fx.toggle) window.DiGiPL.fx.toggle();
            else if (window.DiGiPL.fx.network) window.DiGiPL.fx.network();
          }
        } else if (act === "top") {
          closePanel();
          window.scrollTo({ top: 0, behavior: "smooth" });
        }
      });
    });

    document.body.appendChild(quickEl);
    refresh();
    return quickEl;
  }
  function closePanel() { if (quickEl) quickEl.classList.remove("is-open"); }
  function openPanel() { buildQuick(); quickEl.classList.add("is-open"); refresh(); }

  /* ---------- أحداث عامة ---------- */
  document.addEventListener("click", function (e) {
    if (e.target.closest("[data-qb-search], [data-digipl-search]")) { e.preventDefault(); toggleFinder(); return; }
    if (!e.target.closest(".digipl-quick") && quickEl) quickEl.classList.remove("is-open");
  });
  document.addEventListener("keydown", function (e) {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === "k") { e.preventDefault(); toggleFinder(); return; }
    if (e.key === "Escape") { closeFinder(); if (quickEl) quickEl.classList.remove("is-open"); }
  });
  document.addEventListener("digipl:theme", function () { refresh(); });
  document.addEventListener("digipl:lang", function () { refresh(); });

  function boot() {
    buildQuick();
    if (!document.querySelector("[data-qb-search], [data-digipl-search]")) {
      var fab = document.createElement("button");
      fab.type = "button";
      fab.className = "digipl-quick__search-fab digipl-qb-search";
      fab.setAttribute("data-qb-search", "");
      fab.setAttribute("aria-label", "Search pages · بحث");
      fab.innerHTML = ICONS.search;
      document.body.appendChild(fab);
    }
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();

  window.DiGiPL = window.DiGiPL || {};
  window.DiGiPL.quickbar = {
    open: openPanel, close: closePanel, refresh: refresh,
    toggle: function () { if (quickEl) quickEl.classList.toggle("is-open"); else openPanel(); refresh(); }
  };
})();
