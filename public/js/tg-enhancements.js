(function () {
    const form = document.getElementById('checkout-form');
    const headlessToggle = document.getElementById('toggle-headless-demo');
    const botButton = document.getElementById('tg-run-bot-attack');
    const simulator = document.querySelector('[data-risk-simulator]');
    const simulatorScore = simulator?.querySelector('[data-risk-score]');
    const simulatorAction = simulator?.querySelector('[data-risk-action]');

    function updateSimulator() {
        if (!simulator) return;
        const score = headlessToggle?.checked ? 8 : 0;
        if (simulatorScore) simulatorScore.textContent = `${score}/10`;
        if (simulatorAction) simulatorAction.textContent = score >= 9 ? 'DEVICE BLOCK' : score >= 6 ? 'PHASER CAPTCHA' : 'ALLOW';
        simulator.classList.toggle('elevated', score >= 6);
    }

    headlessToggle?.addEventListener('change', updateSimulator);
    updateSimulator();

    if (form) {
        form.addEventListener('submit', function () {
            if (!headlessToggle?.checked) return;
            const output = document.getElementById('telemetry-payload');
            if (output) output.value = JSON.stringify({
                points: [{x: 1, y: 1, t: 1}], clickCount: 1, dwellTimeMs: 180, isHeadless: true,
            });
        });
    }

    botButton?.addEventListener('click', function () {
        if (headlessToggle) headlessToggle.checked = true;
        const challenge = document.getElementById('demo-challenge');
        if (challenge) challenge.checked = true;
        updateSimulator();
        form?.requestSubmit();
    });
})();
