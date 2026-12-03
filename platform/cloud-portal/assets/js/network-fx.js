/* ============================================================
   DiGiPL-DS — Network FX
   خلف المحتوى (z-index: -1) · لا يتوقف تلقائيًا
   يتبع الماوس: خطوط + جذب خفيف · سرعة واضحة
   تشغيل: data-digipl-fx / data-digipl-fx-auto / DiGiPL.fx.toggle()
   ============================================================ */
(function () {
  "use strict";
  if (window.DiGiPL && window.DiGiPL.fx && window.DiGiPL.fx._bound) return;

  var canvas, ctx, rafId = 0, nodes = [], running = false;
  var W = 0, H = 0, dpr = 1;
  var mouse = { x: -9e3, y: -9e3, on: false };
  var LINK = 150;
  var MOUSE = 210;

  function themeDark() {
    return (document.documentElement.getAttribute("data-theme") || "light") === "dark";
  }
  function palette() {
    return themeDark()
      ? { node: "rgba(88,166,206,.92)", link: "rgba(88,166,206,", mouse: "rgba(194,37,40," }
      : { node: "rgba(2,51,78,.78)",     link: "rgba(2,51,78,",     mouse: "rgba(194,37,40," };
  }
  function count() {
    return Math.max(42, Math.min(110, Math.round((W * H) / 14000)));
  }
  function spawn() {
    nodes = [];
    var n = count();
    for (var i = 0; i < n; i++) {
      nodes.push({
        x: Math.random() * W,
        y: Math.random() * H,
        vx: (Math.random() - .5) * 1.35,
        vy: (Math.random() - .5) * 1.35,
        r: 1.2 + Math.random() * 1.8
      });
    }
  }
  function size() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    W = window.innerWidth;
    H = window.innerHeight;
    canvas.width = Math.round(W * dpr);
    canvas.height = Math.round(H * dpr);
    canvas.style.width = W + "px";
    canvas.style.height = H + "px";
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }
  function ensure() {
    if (canvas) return;
    canvas = document.createElement("canvas");
    canvas.id = "digipl-fx";
    canvas.setAttribute("aria-hidden", "true");
    canvas.style.cssText = "position:fixed;inset:0;z-index:-1;pointer-events:none;display:none";
    document.body.prepend(canvas);
    ctx = canvas.getContext("2d");
  }
  function frame() {
    if (!running) return;
    var p = palette();
    ctx.clearRect(0, 0, W, H);
    var i, j, a, b, dx, dy, d2, d, alpha;
    for (i = 0; i < nodes.length; i++) {
      a = nodes[i];
      if (mouse.on) {
        dx = mouse.x - a.x; dy = mouse.y - a.y; d2 = dx * dx + dy * dy;
        if (d2 < MOUSE * MOUSE && d2 > 16) {
          a.vx += dx * 0.00022;
          a.vy += dy * 0.00022;
        }
      }
      a.x += a.vx; a.y += a.vy;
      if (a.x < -20) a.x = W + 20; else if (a.x > W + 20) a.x = -20;
      if (a.y < -20) a.y = H + 20; else if (a.y > H + 20) a.y = -20;
      var sp = Math.hypot(a.vx, a.vy);
      if (sp > 2.2) { a.vx = a.vx / sp * 2.2; a.vy = a.vy / sp * 2.2; }
    }
    ctx.lineWidth = 1;
    for (i = 0; i < nodes.length; i++) {
      a = nodes[i];
      for (j = i + 1; j < nodes.length; j++) {
        b = nodes[j];
        dx = a.x - b.x; dy = a.y - b.y; d2 = dx * dx + dy * dy;
        if (d2 > LINK * LINK) continue;
        d = Math.sqrt(d2);
        alpha = (1 - d / LINK) * 0.55;
        ctx.strokeStyle = p.link + alpha.toFixed(3) + ")";
        ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke();
      }
      if (mouse.on) {
        dx = a.x - mouse.x; dy = a.y - mouse.y; d2 = dx * dx + dy * dy;
        if (d2 < MOUSE * MOUSE) {
          d = Math.sqrt(d2);
          alpha = (1 - d / MOUSE) * 0.85;
          ctx.strokeStyle = p.mouse + alpha.toFixed(3) + ")";
          ctx.lineWidth = 1.35;
          ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(mouse.x, mouse.y); ctx.stroke();
          ctx.lineWidth = 1;
        }
      }
    }
    ctx.fillStyle = p.node;
    for (i = 0; i < nodes.length; i++) {
      a = nodes[i];
      ctx.beginPath(); ctx.arc(a.x, a.y, a.r, 0, Math.PI * 2); ctx.fill();
    }
    if (mouse.on) {
      ctx.fillStyle = themeDark() ? "rgba(255,255,255,.95)" : "rgba(194,37,40,.9)";
      ctx.beginPath(); ctx.arc(mouse.x, mouse.y, 2.6, 0, Math.PI * 2); ctx.fill();
    }
    rafId = requestAnimationFrame(frame);
  }
  function start() {
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    ensure(); size(); spawn();
    canvas.style.display = "block";
    running = true;
    cancelAnimationFrame(rafId);
    rafId = requestAnimationFrame(frame);
  }
  function stop() {
    running = false;
    cancelAnimationFrame(rafId);
    if (canvas) { ctx && ctx.clearRect(0, 0, W, H); canvas.style.display = "none"; }
  }
  function toggle() { running ? stop() : start(); }

  window.addEventListener("resize", function () { if (running) { size(); spawn(); } });
  window.addEventListener("mousemove", function (e) {
    mouse.x = e.clientX; mouse.y = e.clientY; mouse.on = true;
  }, { passive: true });
  window.addEventListener("mouseleave", function () { mouse.on = false; });
  document.addEventListener("mouseout", function (e) {
    if (!e.relatedTarget) mouse.on = false;
  });
  document.addEventListener("click", function (e) {
    if (e.target.closest("[data-digipl-fx]")) { e.preventDefault(); toggle(); }
  });
  window.addEventListener("digipl:theme", function () { /* palette is live */ });

  window.DiGiPL = window.DiGiPL || {};
  window.DiGiPL.fx = { start: start, stop: stop, toggle: toggle, isOn: function () { return running; }, _bound: true };

  if (document.body && document.body.hasAttribute("data-digipl-fx-auto")) {
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
    else start();
  }
})();
