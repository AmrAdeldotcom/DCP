/* ============================================================
   DiGiPL-DS — digipl-core.js
   Vanilla JS core: theme toggle, fullscreen, component behaviors.
   Everything namespaced under `DiGiPL`. No dependencies.
   ============================================================ */
(function () {
  "use strict";

  var STORAGE_KEY = "digipl-theme";
  var root = document.documentElement;

  /* ---------- Theme ---------- */
  function currentTheme() { return root.getAttribute("data-theme") || "light"; }
  function applyTheme(theme, persist) {
    root.setAttribute("data-theme", theme);
    if (persist !== false) { try { localStorage.setItem(STORAGE_KEY, theme); } catch (e) {} }
    document.querySelectorAll("[data-digipl-theme-label]").forEach(function (el) {
      el.textContent = theme === "dark" ? "Dark" : "Light";
    });
    try { window.dispatchEvent(new window.CustomEvent("digipl:theme", { detail: { theme: theme } })); } catch (e) {}
  }
  function toggleTheme() { applyTheme(currentTheme() === "dark" ? "light" : "dark"); }

  /* ---------- Fullscreen ---------- */
  function toggleFullscreen(el) {
    var target = el && el.dataset ? el.closest("[data-digipl-fullscreen-target]") || document.documentElement : document.documentElement;
    if (document.fullscreenElement) { document.exitFullscreen && document.exitFullscreen(); }
    else if (target.requestFullscreen) { target.requestFullscreen(); }
    else if (target.webkitRequestFullscreen) { target.webkitRequestFullscreen(); }
  }

  /* ---------- Component behaviors (event delegation) ---------- */

  // Tabs
  function initTabs(group) {
    var buttons = group.querySelectorAll("[data-digipl-tab]");
    var panes = group.querySelectorAll("[data-digipl-panel]");
    function show(id) {
      buttons.forEach(function (b) { b.classList.toggle("is-active", b.dataset.digiplTab === id); });
      panes.forEach(function (p) { p.classList.toggle("is-active", p.dataset.digiplPanel === id); });
    }
    buttons.forEach(function (b) {
      b.addEventListener("click", function () { show(b.dataset.digiplTab); });
    });
    if (buttons.length) show(buttons[0].dataset.digiplTab);
  }

  // Accordion
  function initAccordion(acc) {
    acc.querySelectorAll("[data-digipl-acc-head]").forEach(function (head) {
      head.addEventListener("click", function () {
        var item = head.closest("[data-digipl-acc-item]");
        var multi = acc.hasAttribute("data-digipl-acc-multi");
        if (!multi) {
          acc.querySelectorAll("[data-digipl-acc-item].is-open").forEach(function (o) {
            if (o !== item) o.classList.remove("is-open");
          });
        }
        item.classList.toggle("is-open");
      });
    });
  }

  // Dropdown (click toggles, click-outside closes)
  function initDropdown(dd) {
    var btn = dd.querySelector("[data-digipl-dropdown-toggle]");
    var menu = dd.querySelector("[data-digipl-dropdown-menu]");
    if (!btn || !menu) return;
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      dd.classList.toggle("is-open");
    });
    dd.querySelectorAll("[data-digipl-dropdown-item]").forEach(function (it) {
      it.addEventListener("click", function () { dd.classList.remove("is-open"); });
    });
  }

  // Modal
  function openModal(id) {
    var m = document.getElementById(id);
    if (!m) return;
    m.classList.add("is-open");
    document.body.classList.add("digipl-modal-open");
    var f = m.querySelector("[data-digipl-autofocus]") || m.querySelector("input,button");
    if (f) setTimeout(function () { f.focus(); }, 60);
  }
  function closeModal(m) {
    m.classList.remove("is-open");
    document.body.classList.remove("digipl-modal-open");
  }

  // Toast
  function showToast(message, tone) {
    var stack = document.querySelector("[data-digipl-toast-stack]");
    if (!stack) return;
    var t = document.createElement("div");
    t.className = "digipl-toast" + (tone ? " digipl-toast--" + tone : "");
    var dot = document.createElement("span");
    dot.className = "digipl-toast__dot";
    var txt = document.createElement("span");
    txt.className = "digipl-toast__text";
    txt.textContent = message;
    var x = document.createElement("button");
    x.className = "digipl-toast__close";
    x.setAttribute("aria-label", "Dismiss");
    x.innerHTML = '<svg class="digipl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6L6 18"/></svg>';
    x.addEventListener("click", function () { dismiss(t); });
    t.appendChild(dot); t.appendChild(txt); t.appendChild(x);
    stack.appendChild(t);
    requestAnimationFrame(function () { t.classList.add("is-in"); });
    setTimeout(function () { dismiss(t); }, 4200);
  }
  function dismiss(t) {
    t.classList.remove("is-in");
    t.addEventListener("transitionend", function () { t.remove(); }, { once: true });
    setTimeout(function () { t.remove(); }, 350);
  }

  /* ---------- Global click handling ---------- */
  document.addEventListener("click", function (e) {
    // modal triggers / closes
    var openBtn = e.target.closest("[data-digipl-modal-open]");
    if (openBtn) { openModal(openBtn.getAttribute("data-digipl-modal-open")); return; }
    var closeBtn = e.target.closest("[data-digipl-modal-close]");
    if (closeBtn) { closeModal(closeBtn.closest(".digipl-modal")); return; }
    // dropdown click-outside
    if (!e.target.closest(".digipl-dropdown")) {
      document.querySelectorAll(".digipl-dropdown.is-open").forEach(function (dd) { dd.classList.remove("is-open"); });
    }
    // toast trigger helper (for demos)
    var toastBtn = e.target.closest("[data-digipl-toast]");
    if (toastBtn) {
      showToast(toastBtn.getAttribute("data-digipl-toast") || "Toast", toastBtn.getAttribute("data-digipl-tone") || "");
    }
    // alert dismiss
    var alertClose = e.target.closest("[data-digipl-alert-close]");
    if (alertClose) {
      var al = alertClose.closest(".digipl-alert");
      if (al) al.classList.add("is-dismissed");
    }
  });

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
      document.querySelectorAll(".digipl-modal.is-open").forEach(closeModal);
      document.querySelectorAll(".digipl-dropdown.is-open").forEach(function (dd) { dd.classList.remove("is-open"); });
    }
  });

  function fillUserIP() {
    var nodes = document.querySelectorAll("[data-user-ip]");
    if (!nodes.length) return;
    function fallback() {
      nodes.forEach(function (n) { if (!n.textContent || n.textContent === "…") n.textContent = "—"; });
    }
    var c;
    try { c = new XMLHttpRequest(); } catch (e) { fallback(); return; }
    try {
      c.open("GET", "https://api.ipify.org?format=json", true);
      c.timeout = 5000;
      c.onload = function () {
        try {
          var ip = JSON.parse(c.responseText).ip;
          nodes.forEach(function (n) { n.textContent = ip || "—"; });
        } catch (e) { fallback(); }
      };
      c.onerror = fallback;
      c.ontimeout = fallback;
      c.send();
    } catch (e) { fallback(); }
  }

  /* ---------- Init on DOMContentLoaded ---------- */
  function init() {
    // افتراض النظام: light — الدارك فقط عند اختيار المستخدم (لا نتبع prefers-color-scheme)
    if (!root.hasAttribute("data-theme")) {
      var pre = null;
      try { pre = localStorage.getItem(STORAGE_KEY); } catch (e) {}
      applyTheme(pre === "dark" ? "dark" : "light", false);
    }
    fillUserIP();
    // theme buttons
    document.querySelectorAll("[data-digipl-theme-toggle]").forEach(function (b) {
      b.addEventListener("click", toggleTheme);
    });
    // fullscreen buttons
    document.querySelectorAll("[data-digipl-fullscreen]").forEach(function (b) {
      b.addEventListener("click", function () { toggleFullscreen(b); });
    });
    // tabs / accordions / dropdowns
    document.querySelectorAll("[data-digipl-tabs]").forEach(initTabs);
    document.querySelectorAll("[data-digipl-accordion]").forEach(initAccordion);
    document.querySelectorAll(".digipl-dropdown").forEach(initDropdown);
    // avatar initials generation
    document.querySelectorAll(".digipl-avatar[data-digipl-initials]").forEach(function (a) {
      a.textContent = initialsOf(a.getAttribute("data-digipl-initials"));
    });
  }
  function initialsOf(name) {
    return String(name).trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0); }).join("").toUpperCase();
  }

  /* ---------- Direction (RTL/LTR) ---------- */
  var DIR_KEY = "digipl-dir";
  function currentDir() { return document.documentElement.getAttribute("dir") || "ltr"; }
  function applyDir(d, persist) {
    document.documentElement.setAttribute("dir", d);
    if (persist !== false) { try { localStorage.setItem(DIR_KEY, d); } catch (e) {} }
    document.querySelectorAll("[data-digipl-dir-label]").forEach(function (el) {
      el.textContent = d.toUpperCase();
    });
    try { window.dispatchEvent(new window.CustomEvent("digipl:dir", { detail: { dir: d } })); } catch (e) {}
  }
  function toggleDir() { applyDir(currentDir() === "rtl" ? "ltr" : "rtl"); }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();

  document.querySelectorAll("[data-digipl-dir-toggle]").forEach(function (b) {
    b.addEventListener("click", toggleDir);
  });
  applyDir(currentDir(), false); // sync labels after DOM ready

  /* ---------- Language dropdown (globe) ---------- */
  document.querySelectorAll("[data-digipl-set-dir]").forEach(function (it) {
    it.addEventListener("click", function () {
      var d = it.getAttribute("data-digipl-set-dir") === "rtl" ? "rtl" : "ltr";
      applyDir(d, true);
      document.querySelectorAll(".digipl-lang-item").forEach(function (li) {
        li.classList.toggle("is-active", li.getAttribute("data-digipl-set-dir") === d);
      });
    });
  });
  document.querySelectorAll(".digipl-lang-item").forEach(function (li) {
    li.classList.toggle("is-active", li.getAttribute("data-digipl-set-dir") === currentDir());
  });

  /* ---------- Logo: أعد الـ fill الكانوني وخلي CSS (--digipl-logo-navy) يلون ---------- */
  function paintLogos() {
    document.querySelectorAll(".digipl-logo svg path, .pg-logo--svg path, .idx-logo path, .digipl-login-mark path").forEach(function (p) {
      var f = (p.getAttribute("fill") || "").toLowerCase();
      if (f === "#ffffff" || f === "#fff" || f === "white") p.setAttribute("fill", "#02334E");
    });
    var y = String(new Date().getFullYear());
    document.querySelectorAll(".ds-foot__year, [data-fh-year]").forEach(function (el) { el.textContent = y; });
  }
  window.digiplPaintLogos = paintLogos;
  paintLogos();
  var logoObs = new MutationObserver(function () { paintLogos(); });
  logoObs.observe(document.documentElement, { attributes: true, attributeFilter: ["data-theme"] });
  window.addEventListener("digipl:theme", paintLogos);

  /* ---------- Public API ---------- */
  window.DiGiPL = {
    theme: { get: currentTheme, set: applyTheme, toggle: toggleTheme },
    dir: { get: currentDir, set: applyDir, toggle: toggleDir },
    fullscreen: toggleFullscreen,
    modal: { open: openModal, close: closeModal },
    toast: showToast,
    initials: initialsOf,
    logo: { paint: paintLogos }
  };
})();
