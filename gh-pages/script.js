(function () {
  "use strict";

  // Floating particles for the ambient 3D scene.
  var host = document.getElementById("particles");
  if (host) {
    var count = window.innerWidth < 700 ? 18 : 42;
    var frag = document.createDocumentFragment();
    for (var i = 0; i < count; i++) {
      var dot = document.createElement("span");
      dot.className = "particle";
      dot.style.left = (Math.random() * 100).toFixed(2) + "%";
      dot.style.top = (Math.random() * 100).toFixed(2) + "%";
      dot.style.animationDelay = (Math.random() * 9).toFixed(2) + "s";
      dot.style.animationDuration = (7 + Math.random() * 6).toFixed(2) + "s";
      frag.appendChild(dot);
    }
    host.appendChild(frag);
  }

  // Pointer-driven 3D tilt. The shield keeps its idle float animation,
  // so tilt is applied to an inner wrapper via a CSS variable-free transform.
  var tiltTargets = document.querySelectorAll("[data-tilt]");
  tiltTargets.forEach(function (el) {
    var depth = parseFloat(el.getAttribute("data-depth") || "9");
    var idle = el.classList.contains("shield");

    el.addEventListener("pointermove", function (e) {
      if (idle) return; // hero shield animates on its own
      var r = el.getBoundingClientRect();
      var x = (e.clientX - r.left) / r.width - 0.5;
      var y = (e.clientY - r.top) / r.height - 0.5;
      el.style.transform =
        "perspective(900px) rotateX(" + (-y * depth).toFixed(2) + "deg) " +
        "rotateY(" + (x * depth).toFixed(2) + "deg) translateZ(12px)";
    });

    el.addEventListener("pointerleave", function () {
      el.style.transform = "";
    });
  });

  // The shield gets a separate, subtler tilt that layers over its animation.
  var shield = document.querySelector(".shield");
  var stage = document.getElementById("stage");
  if (shield && stage) {
    stage.addEventListener("pointermove", function (e) {
      var r = stage.getBoundingClientRect();
      var x = (e.clientX - r.left) / r.width - 0.5;
      var y = (e.clientY - r.top) / r.height - 0.5;
      shield.style.animationPlayState = "paused";
      shield.style.transform =
        "translateY(-8px) rotateY(" + (x * 34).toFixed(2) + "deg) " +
        "rotateX(" + (-y * 18).toFixed(2) + "deg)";
    });
    stage.addEventListener("pointerleave", function () {
      shield.style.animationPlayState = "running";
      shield.style.transform = "";
    });
  }

  // Reveal on scroll.
  var revealItems = document.querySelectorAll(".section__head, .card, .check, .terminal");
  revealItems.forEach(function (el) { el.classList.add("reveal"); });

  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.15 });
    revealItems.forEach(function (el) { io.observe(el); });
  } else {
    revealItems.forEach(function (el) { el.classList.add("is-visible"); });
  }
})();
