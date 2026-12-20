/* WedTrust.lk - Christmas snow effect
 * Runs ONLY in December (Dec 1 - Dec 31). From January 1 it switches itself off automatically.
 * Add to every page, just before </body>:
 *   <script src="snow.js" defer></script>
 */
(function () {
  var now = new Date();
  if (now.getMonth() !== 11) return; // 11 = December. Any other month: do nothing.

  // Respect users who turned off animations on their device
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  function start() {
    var canvas = document.createElement('canvas');
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText =
      'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:9999;';
    document.body.appendChild(canvas);

    var ctx = canvas.getContext('2d');
    var W, H, flakes = [];
    var isMobile = window.innerWidth < 768;
    var COUNT = isMobile ? 45 : 110; // fewer flakes on phones = smooth + battery friendly

    function resize() {
      var dpr = window.devicePixelRatio || 1;
      W = window.innerWidth;
      H = window.innerHeight;
      canvas.width = W * dpr;
      canvas.height = H * dpr;
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    function makeFlake(randomY) {
      return {
        x: Math.random() * W,
        y: randomY ? Math.random() * H : -10,
        r: Math.random() * 2.6 + 1.2,      // size
        speed: Math.random() * 0.8 + 0.4,  // fall speed
        drift: Math.random() * 0.6 - 0.3,  // sideways wind
        sway: Math.random() * Math.PI * 2,
        alpha: Math.random() * 0.5 + 0.5
      };
    }

    resize();
    for (var i = 0; i < COUNT; i++) flakes.push(makeFlake(true));
    window.addEventListener('resize', resize);

    var running = true;
    document.addEventListener('visibilitychange', function () {
      running = !document.hidden;
      if (running) requestAnimationFrame(draw);
    });

    function draw() {
      if (!running) return;
      ctx.clearRect(0, 0, W, H);
      for (var i = 0; i < flakes.length; i++) {
        var f = flakes[i];
        f.sway += 0.01;
        f.y += f.speed;
        f.x += f.drift + Math.sin(f.sway) * 0.4;
        if (f.y > H + 10 || f.x < -10 || f.x > W + 10) flakes[i] = makeFlake(false);

        ctx.beginPath();
        ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(255,255,255,' + f.alpha + ')';
        // soft shadow so white snow still shows on the beige (#D0BBA0) background
        ctx.shadowColor = 'rgba(86,14,27,0.35)';
        ctx.shadowBlur = 3;
        ctx.fill();
      }
      requestAnimationFrame(draw);
    }
    requestAnimationFrame(draw);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
