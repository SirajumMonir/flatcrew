/* Sakuga VFX Particle & Impact Burst Engine */
document.addEventListener("click", (e) => {
  const target = e.target.closest(".btn-sakuga");
  if (!target) return;

  createImpactBurst(e.clientX, e.clientY);
});

function createImpactBurst(x, y) {
  const particleCount = 10;
  const colors = ["#00F0FF", "#FF2A5F", "#FFB800", "#FFFFFF"];

  for (let i = 0; i < particleCount; i++) {
    const particle = document.createElement("div");
    particle.className = "sakuga-spark";
    
    const color = colors[Math.floor(Math.random() * colors.length)];
    const angle = Math.random() * Math.PI * 2;
    const speed = Math.random() * 60 + 20;
    const destinationX = x + Math.cos(angle) * speed;
    const destinationY = y + Math.sin(angle) * speed;

    particle.style.cssText = `
      position: fixed;
      left: ${x}px;
      top: ${y}px;
      width: 4px;
      height: 4px;
      background-color: ${color};
      border-radius: 50%;
      pointer-events: none;
      z-index: 9999;
      box-shadow: 0 0 8px ${color};
      transition: transform 0.4s cubic-bezier(0.25, 1, 0.5, 1), opacity 0.4s ease;
    `;

    document.body.appendChild(particle);

    requestAnimationFrame(() => {
      particle.style.transform = `translate(${destinationX - x}px, ${destinationY - y}px) scale(0)`;
      particle.style.opacity = "0";
    });

    setTimeout(() => {
      particle.remove();
    }, 400);
  }
}