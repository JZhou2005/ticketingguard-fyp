(function () {
    const form = document.getElementById('checkout-form');
    const output = document.getElementById('telemetry-payload');
    const pointsNode = document.getElementById('telemetry-points');
    const jitterNode = document.getElementById('telemetry-jitter');
    const headlessNode = document.getElementById('telemetry-headless');

    const startedAt = Date.now();
    const points = [];
    let lastSample = 0;
    let clickCount = 0;

    function meanJitter() {
        if (points.length < 3) return 0;
        let total = 0;
        for (let index = 2; index < points.length; index++) {
            const first = Math.atan2(points[index - 1].y - points[index - 2].y, points[index - 1].x - points[index - 2].x);
            const second = Math.atan2(points[index].y - points[index - 1].y, points[index].x - points[index - 1].x);
            total += Math.abs(second - first);
        }
        return total / (points.length - 2);
    }

    function updateStream() {
        if (pointsNode) pointsNode.textContent = String(points.length);
        if (jitterNode) jitterNode.textContent = meanJitter().toFixed(3);
        if (headlessNode) headlessNode.textContent = String(Boolean(navigator.webdriver || /HeadlessChrome/i.test(navigator.userAgent)));
    }

    window.addEventListener('pointermove', function (event) {
        const now = performance.now();
        if (now - lastSample < 40) return;
        points.push({ x: Math.round(event.clientX), y: Math.round(event.clientY), t: Math.round(now) });
        if (points.length > 60) points.shift();
        lastSample = now;
        updateStream();
    }, { passive: true });
    window.addEventListener('click', function () { clickCount++; }, { passive: true });

    updateStream();
    if (form && output) {
        form.addEventListener('submit', function () {
            output.value = JSON.stringify({
                points: points,
                clickCount: clickCount,
                dwellTimeMs: Date.now() - startedAt,
                isHeadless: Boolean(navigator.webdriver || /HeadlessChrome/i.test(navigator.userAgent))
            });
        });
    }
})();
