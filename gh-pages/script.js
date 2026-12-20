(function () {
  "use strict";

  var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* ---------- Ambient particles ---------- */
  var host = document.getElementById("particles");
  if (host) {
    var frag = document.createDocumentFragment();
    var dotCount = window.innerWidth < 700 ? 16 : 38;
    var starCount = window.innerWidth < 700 ? 28 : 64;

    for (var i = 0; i < dotCount; i++) {
      var dot = document.createElement("span");
      dot.className = "particle";
      dot.style.left = (Math.random() * 100).toFixed(2) + "%";
      dot.style.top = (Math.random() * 100).toFixed(2) + "%";
      dot.style.animationDelay = (Math.random() * 9).toFixed(2) + "s";
      dot.style.animationDuration = (7 + Math.random() * 6).toFixed(2) + "s";
      frag.appendChild(dot);
    }
    for (var j = 0; j < starCount; j++) {
      var star = document.createElement("span");
      star.className = "star";
      star.style.left = (Math.random() * 100).toFixed(2) + "%";
      star.style.top = (Math.random() * 100).toFixed(2) + "%";
      star.style.animationDelay = (Math.random() * 5).toFixed(2) + "s";
      frag.appendChild(star);
    }
    host.appendChild(frag);
  }

  /* ---------- Smooth scrolling with sticky-header offset ---------- */
  var topbar = document.getElementById("topbar");
  function headerOffset() {
    return topbar ? topbar.getBoundingClientRect().height + 14 : 16;
  }

  document.querySelectorAll("a[data-scroll]").forEach(function (link) {
    link.addEventListener("click", function (e) {
      var id = link.getAttribute("href");
      if (!id || id.charAt(0) !== "#") return;
      var target = document.querySelector(id);
      if (!target) return;

      e.preventDefault();
      var top = target.getBoundingClientRect().top + window.pageYOffset - headerOffset();
      window.scrollTo({ top: top, behavior: reduceMotion ? "auto" : "smooth" });
      history.replaceState(null, "", id);
    });
  });

  /* ---------- Scroll progress + parallax ---------- */
  var progress = document.getElementById("scrollProgress");
  var parallaxItems = document.querySelectorAll("[data-parallax]");
  var ticking = false;

  function onScrollFrame() {
    var doc = document.documentElement;
    var max = doc.scrollHeight - window.innerHeight;
    var pct = max > 0 ? (window.pageYOffset / max) * 100 : 0;
    if (progress) progress.style.width = pct.toFixed(2) + "%";

    if (!reduceMotion) {
      parallaxItems.forEach(function (el) {
        var speed = parseFloat(el.getAttribute("data-parallax") || "0");
        var r = el.getBoundingClientRect();
        var delta = (r.top + r.height / 2 - window.innerHeight / 2) * speed;
        el.style.transform = "translate3d(0, " + delta.toFixed(2) + "px, 0)";
      });
    }
    ticking = false;
  }

  window.addEventListener("scroll", function () {
    if (!ticking) {
      window.requestAnimationFrame(onScrollFrame);
      ticking = true;
    }
  }, { passive: true });
  onScrollFrame();

  /* ---------- Cursor light with easing ---------- */
  var glow = document.getElementById("cursorGlow");
  if (glow && !reduceMotion) {
    var targetX = window.innerWidth / 2;
    var targetY = window.innerHeight / 2;
    var currentX = targetX;
    var currentY = targetY;

    window.addEventListener("pointermove", function (e) {
      targetX = e.clientX;
      targetY = e.clientY;
      glow.style.opacity = "1";
    }, { passive: true });

    document.addEventListener("pointerleave", function () {
      glow.style.opacity = "0";
    });

    (function easeGlow() {
      currentX += (targetX - currentX) * 0.12;
      currentY += (targetY - currentY) * 0.12;
      glow.style.transform = "translate3d(" + currentX.toFixed(1) + "px, " + currentY.toFixed(1) + "px, 0)";
      window.requestAnimationFrame(easeGlow);
    })();
  }

  /* ---------- 3D tilt surfaces ---------- */
  if (!reduceMotion) {
    document.querySelectorAll("[data-tilt]").forEach(function (el) {
      var depth = parseFloat(el.getAttribute("data-depth") || "10");

      el.addEventListener("pointermove", function (e) {
        var r = el.getBoundingClientRect();
        var x = (e.clientX - r.left) / r.width;
        var y = (e.clientY - r.top) / r.height;
        el.style.setProperty("--ry", ((x - 0.5) * depth * 2).toFixed(2) + "deg");
        el.style.setProperty("--rx", ((0.5 - y) * depth * 2).toFixed(2) + "deg");
        el.style.setProperty("--mx", (x * 100).toFixed(1) + "%");
        el.style.setProperty("--my", (y * 100).toFixed(1) + "%");
        el.style.setProperty("--tz", "14px");
      });

      el.addEventListener("pointerleave", function () {
        el.style.setProperty("--ry", "0deg");
        el.style.setProperty("--rx", "0deg");
        el.style.setProperty("--mx", "50%");
        el.style.setProperty("--my", "50%");
        el.style.setProperty("--tz", "0px");
      });
    });
  }

  /* ---------- Hero prism follows the cursor ---------- */
  var prism = document.getElementById("prism");
  var stage = document.getElementById("stage");
  if (prism && stage && !reduceMotion) {
    stage.addEventListener("pointermove", function (e) {
      var r = stage.getBoundingClientRect();
      var x = (e.clientX - r.left) / r.width - 0.5;
      var y = (e.clientY - r.top) / r.height - 0.5;
      prism.style.animationPlayState = "paused";
      prism.style.transform =
        "translateY(-10px) rotateY(" + (x * 42).toFixed(2) + "deg) " +
        "rotateX(" + (-y * 22).toFixed(2) + "deg)";
    });
    stage.addEventListener("pointerleave", function () {
      prism.style.animationPlayState = "running";
      prism.style.transform = "";
    });
  }

  /* ---------- Reveal on scroll ---------- */
  var revealItems = document.querySelectorAll(".section__head, .card, .step, .check, .terminal, .cta__panel");
  revealItems.forEach(function (el) { el.classList.add("reveal"); });

  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.14 });
    revealItems.forEach(function (el) { io.observe(el); });
  } else {
    revealItems.forEach(function (el) { el.classList.add("is-visible"); });
  }
})();
