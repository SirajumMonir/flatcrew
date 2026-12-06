/* Sakuga-VFX Paper-Ink Particle Burst & Frame-Based HUD Toast Engine */
function prefersReducedMotion() {
  return typeof window !== "undefined"
    && typeof window.matchMedia === "function"
    && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
}

document.addEventListener("click", (e) => {
  const target = e.target.closest(".sakuga-btn, .btn-sakuga");
  if (!target || target.disabled) return;

  createImpactBurst(e.clientX, e.clientY);
});

  function createImpactBurst(x, y, palette = ["#111318", "#0066FF", "#E6004C", "#B45309"]) {
    if (prefersReducedMotion()) return;

    const particleCount = 10;
    for (let i = 0; i < particleCount; i++) {
      const particle = document.createElement("div");
      particle.className = "sakuga-spark";

      const color = palette[Math.floor(Math.random() * palette.length)];
      const angle = Math.random() * Math.PI * 2;
      const speed = Math.random() * 54 + 18;
      const destinationX = x + Math.cos(angle) * speed;
      const destinationY = y + Math.sin(angle) * speed;

      particle.style.cssText = `
      position: fixed;
      left: ${x}px;
      top: ${y}px;
      width: 5px;
      height: 5px;
      background-color: ${color};
      border: 1px solid #111318;
      border-radius: 1px;
      pointer-events: none;
      z-index: 10001;
      transition: transform 0.36s cubic-bezier(0.25, 1, 0.5, 1), opacity 0.36s ease;
    `;

      document.body.appendChild(particle);

      requestAnimationFrame(() => {
        particle.style.transform = `translate(${destinationX - x}px, ${destinationY - y}px) scale(0)`;
        particle.style.opacity = "0";
      });

      setTimeout(() => {
        particle.remove();
      }, 380);
    }
  }

  /**
   * Display a Sakuga-VFX styled HUD toast notification (replaces native browser alerts).
   * @param {string} message
   * @param {"info"|"success"|"warning"|"error"} [type="info"]
   * @param {number} [duration=3800]
   */
  function showSakugaToast(message, type = "info", duration = 3800) {
    let container = document.getElementById("sakugaToastContainer");
    if (!container) {
      container = document.createElement("div");
      container.id = "sakugaToastContainer";
      container.className = "sakuga-toast-container";
      document.body.appendChild(container);
    }

    const config = {
    info: { label: "HUD // NOTICE", sfx: "ズザッ", palette: ["#111318", "#0066FF"] },
      success: { label: "HUD // SYNC OK", sfx: "バチッ!", palette: ["#111318", "#047857", "#0066FF"] },
      warning: { label: "HUD // CAUTION", sfx: "ビクッ!", palette: ["#111318", "#B45309"] },
      error: { label: "HUD // ALERT", sfx: "ドン!", palette: ["#111318", "#E6004C", "#B45309"] }
    };

    const meta = config[type] || config.info;
    const toast = document.createElement("div");
    const variantClass = (type === "error" || type === "warning" || type === "success")
      ? ` sakuga-toast--${type}`
      : "";
    toast.className = `sakuga-toast${variantClass}`;
    toast.setAttribute("role", "status");
    toast.title = "Click to dismiss";

    const header = document.createElement("div");
    header.className = "sakuga-toast__header";

    const tag = document.createElement("span");
    tag.className = "sakuga-toast__tag";
    tag.textContent = meta.label;

    const sfx = document.createElement("span");
    sfx.className = "sakuga-toast__sfx";
    sfx.textContent = meta.sfx;

    const body = document.createElement("div");
    body.textContent = String(message || "");

    header.appendChild(tag);
    header.appendChild(sfx);
    toast.appendChild(header);
    toast.appendChild(body);
    container.appendChild(toast);

    // Trigger landing impact spark at toast edge
    requestAnimationFrame(() => {
      const rect = toast.getBoundingClientRect();
      if (rect.width > 0) {
        createImpactBurst(rect.left + 8, rect.top + rect.height / 2, meta.palette);
      }
    });

    let dismissed = false;
    const dismiss = () => {
      if (dismissed) return;
      dismissed = true;
      clearTimeout(timerId);
      if (prefersReducedMotion()) {
        toast.remove();
        return;
      }
      toast.classList.add("is-leaving");
      setTimeout(() => toast.remove(), 190);
    };

    toast.addEventListener("click", dismiss);
    const timerId = setTimeout(dismiss, duration);
  }

  window.showSakugaToast = showSakugaToast;
