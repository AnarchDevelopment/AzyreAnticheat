/*
 * Minecraft-style bitmap font renderer.
 * Uses font/normal.png (16x16 grid of 8x8 cells, glyph in top-left 6x7 px).
 * Every text node is replaced by <span class="pf-glyph"> tiles so the font
 * works without @font-face and keeps crisp pixel edges at any integer scale.
 */
(function () {
  "use strict";

  var CELL = 8;
  var GLYPH_W = 6;
  var GLYPH_H = 7;
  var ATLAS_SIZE = 128;

  // Characters that are not in the 256-cell atlas are mapped to close ASCII.
  var FALLBACK = {
    183: 46,    // ·  -> .
    8212: 45,   // —  -> -
    8211: 45,   // –  -> -
    8217: 39,   // ’  -> '
    8599: 94,   // ↗  -> ^
    8595: 118,  // ↓  -> v
    8961: 126,  // ⌁  -> ~
    9876: 43,   // ⚔  -> +
    9673: 111,  // ◎  -> o
    8984: 42,   // ⌘  -> *
    160: 32     // nbsp -> space
  };

  function scaleFor(el) {
    var raw = window.getComputedStyle(el).getPropertyValue("--pf-scale");
    var value = parseFloat(raw);
    return isFinite(value) && value > 0 ? value : 2;
  }

  function makeGlyph(ch, scale) {
    var span = document.createElement("span");
    span.className = "pf-glyph";
    span.setAttribute("aria-hidden", "true");

    var code = ch.charCodeAt(0);
    if (Object.prototype.hasOwnProperty.call(FALLBACK, code)) code = FALLBACK[code];
    if (code < 32 || code > 255) code = 63; // '?'

    span.style.width = GLYPH_W * scale + "px";
    span.style.height = GLYPH_H * scale + "px";

    if (code === 32) {
      span.classList.add("pf-space");
      return span;
    }

    var col = code % 16;
    var row = Math.floor(code / 16);
    span.style.backgroundSize = ATLAS_SIZE * scale + "px " + ATLAS_SIZE * scale + "px";
    span.style.backgroundPosition = -col * CELL * scale + "px " + -row * CELL * scale + "px";
    return span;
  }

  function convertTextNode(node) {
    var text = node.nodeValue;
    if (!text) return;

    var parent = node.parentNode;
    if (!parent) return;

    var scale = scaleFor(parent);
    var frag = document.createDocumentFragment();

    for (var i = 0; i < text.length; i++) {
      var ch = text.charAt(i);
      if (ch === "\n" || ch === "\r") {
        frag.appendChild(document.createElement("br"));
        continue;
      }
      if (ch === "\t") ch = " ";
      frag.appendChild(makeGlyph(ch, scale));
    }

    // Preserve the original text for screen readers / copy-paste semantics.
    var sr = document.createElement("span");
    sr.className = "pf-sr";
    sr.textContent = text;
    frag.insertBefore(sr, frag.firstChild);

    parent.replaceChild(frag, node);
    if (parent.closest("pre, code")) {
      parent.style.whiteSpace = "normal";
    }
  }

  function render(root) {
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
      acceptNode: function (node) {
        if (!node.nodeValue || !node.nodeValue.length) return NodeFilter.FILTER_REJECT;
        var el = node.parentElement;
        if (!el) return NodeFilter.FILTER_REJECT;
        if (el.closest("script, style, noscript, textarea, .pf-sr")) return NodeFilter.FILTER_REJECT;
        if (el.hasAttribute("data-pf-skip")) return NodeFilter.FILTER_REJECT;
        return NodeFilter.FILTER_ACCEPT;
      }
    });

    var nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(convertTextNode);
  }

  function init() {
    render(document.body);
    document.documentElement.classList.add("pf-ready");
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
