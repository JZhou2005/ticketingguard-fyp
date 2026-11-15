(function () {
    const configNode = document.getElementById('challenge-config');
    const statusNode = document.getElementById('challenge-status');
    const successDialog = document.getElementById('challenge-complete-dialog');
    if (!configNode || !statusNode) return;
    let sending = false;
    const timerNode = document.getElementById('challenge-timer');
    const holdTimerNode = document.getElementById('hold-timer');
    const expiresAt = Date.parse(configNode.dataset.expiresAt);
    const holdExpiresAt = Date.parse(configNode.dataset.holdExpiresAt);
    let expired = false;
    function updateTimer() {
        const seconds = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
        const holdSeconds = Math.max(0, Math.ceil((holdExpiresAt - Date.now()) / 1000));
        if (timerNode) timerNode.textContent = String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
        if (holdTimerNode) holdTimerNode.textContent = String(Math.floor(holdSeconds / 60)).padStart(2, '0') + ':' + String(holdSeconds % 60).padStart(2, '0');
        if ((seconds === 0 || holdSeconds === 0) && !expired && !sending) {
            expired = true;
            statusNode.textContent = holdSeconds === 0
                ? 'The ten-minute ticket hold expired and its stock is being released.'
                : 'This 30-second attempt expired. Your tickets remain pending; you can retry.';
            statusNode.classList.add('error');
            window.location.assign(configNode.dataset.pendingUrl);
        }
    }
    setInterval(updateTimer, 1000);
    updateTimer();
    if (!window.Phaser) {
        statusNode.textContent = 'The challenge engine could not load. Check the internet connection and refresh.';
        statusNode.classList.add('error');
        return;
    }

    const targetX = Number(configNode.dataset.targetX);
    const targetY = Number(configNode.dataset.targetY);
    let startedAt = 0;
    let points = [];

    async function submitProof() {
        if (sending || expired) return;
        sending = true;
        statusNode.textContent = 'Checking the one-time challenge proof…';
        try {
            const proofPoints = points.length > 80
                ? [points[0], ...points.slice(-79)]
                : points;
            const response = await fetch(configNode.dataset.verifyUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': configNode.dataset.csrf
                },
                body: JSON.stringify({
                    nonce: configNode.dataset.nonce,
                    duration_ms: Date.now() - startedAt,
                    points: proofPoints
                })
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Verification failed.');
            statusNode.textContent = data.message;
            statusNode.classList.add('success');
            if (successDialog && typeof successDialog.showModal === 'function') successDialog.showModal();
            else if (successDialog) successDialog.setAttribute('open', 'open');

            const checkoutResponse = await fetch(data.checkout, {
                method: 'POST',
                headers: {
                    'Accept': 'text/html',
                    'X-CSRF-TOKEN': configNode.dataset.csrf
                }
            });
            if (!checkoutResponse.ok) {
                throw new Error('Verification passed, but checkout could not be completed. Return to the cart and try again.');
            }
            window.location.assign(checkoutResponse.url);
        } catch (error) {
            if (successDialog && successDialog.open) successDialog.close();
            statusNode.textContent = error.message;
            statusNode.classList.add('error');
            sending = false;
        }
    }

    new Phaser.Game({
        type: Phaser.AUTO,
        parent: 'challenge-game',
        width: 640,
        height: 360,
        backgroundColor: '#10231d',
        scene: {
            create: function () {
                const scene = this;
                scene.add.text(24, 22, 'Drag the pass into the scanner', { fontFamily: 'Arial', fontSize: '18px', color: '#ffffff' });
                const target = scene.add.rectangle(targetX, targetY, 118, 86, 0x116d4e, 0.32).setStrokeStyle(3, 0xc9f05b);
                scene.add.text(targetX, targetY, 'SCANNER', { fontFamily: 'Arial', fontSize: '13px', color: '#c9f05b' }).setOrigin(0.5);
                scene.tweens.add({ targets: target, alpha: 0.55, duration: 700, yoyo: true, repeat: -1 });

                const pass = scene.add.container(95, 190);
                pass.add(scene.add.rectangle(0, 0, 126, 72, 0xc9f05b).setStrokeStyle(2, 0xffffff));
                pass.add(scene.add.text(0, -8, 'VIP PASS', { fontFamily: 'Arial', fontStyle: 'bold', fontSize: '17px', color: '#10231d' }).setOrigin(0.5));
                pass.add(scene.add.text(0, 15, 'ONE-TIME', { fontFamily: 'Arial', fontSize: '10px', color: '#315a4d' }).setOrigin(0.5));
                pass.setSize(126, 72).setInteractive({ useHandCursor: true });
                scene.input.setDraggable(pass);

                scene.input.on('dragstart', function (_pointer, object) {
                    if (object !== pass || sending) return;
                    startedAt = Date.now();
                    points = [{ x: Math.round(object.x), y: Math.round(object.y), t: 0 }];
                    statusNode.textContent = 'Movement capture started. Place the pass inside the scanner.';
                    statusNode.className = 'challenge-status';
                });
                scene.input.on('drag', function (_pointer, object, dragX, dragY) {
                    if (object !== pass || sending) return;
                    object.x = Phaser.Math.Clamp(dragX, 64, 576);
                    object.y = Phaser.Math.Clamp(dragY, 50, 310);
                    const elapsed = Date.now() - startedAt;
                    if (!points.length || elapsed - points[points.length - 1].t >= 35) {
                        points.push({ x: Math.round(object.x), y: Math.round(object.y), t: elapsed });
                    }
                });
                scene.input.on('dragend', function (_pointer, object) {
                    if (object !== pass || sending) return;
                    points.push({ x: Math.round(object.x), y: Math.round(object.y), t: Date.now() - startedAt });
                    const distance = Phaser.Math.Distance.Between(object.x, object.y, targetX, targetY);
                    if (distance <= 72) submitProof();
                    else statusNode.textContent = 'The pass missed the scanner. Try again with a natural drag.';
                });
            }
        }
    });
})();
