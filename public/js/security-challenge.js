(function () {
    const configNode = document.getElementById('challenge-config');
    const gameNode = document.getElementById('challenge-game');
    const statusNode = document.getElementById('challenge-status');
    const controlStatusNode = document.getElementById('challenge-control-status');
    const verifyPositionButton = document.getElementById('challenge-verify-position');
    const retryForm = document.getElementById('challenge-retry-form');
    const successDialog = document.getElementById('challenge-complete-dialog');
    if (!configNode || !gameNode || !statusNode) return;

    let sending = false;
    let expired = false;
    let startedAt = 0;
    let points = [];
    let activePointerId = null;
    let passObject = null;
    let targetX = 0;
    let targetY = 0;
    let movePassTo = null;

    const timerNode = document.getElementById('challenge-timer');
    const holdTimerNode = document.getElementById('hold-timer');
    const expiresAt = Date.parse(configNode.dataset.expiresAt);
    const holdExpiresAt = Date.parse(configNode.dataset.holdExpiresAt);
    const movementButtons = Array.from(document.querySelectorAll('[data-challenge-move]'));

    function setStatus(message, state) {
        statusNode.textContent = message;
        statusNode.classList.remove('success', 'error');
        if (state) statusNode.classList.add(state);
    }

    function setControlStatus(message) {
        if (controlStatusNode) controlStatusNode.textContent = message;
    }

    function updateControls() {
        movementButtons.forEach((button) => { button.disabled = sending || expired || !movePassTo; });
        if (verifyPositionButton) verifyPositionButton.disabled = sending || expired || !movePassTo || points.length < 2;
    }

    function expireChallenge(message) {
        if (expired) return;
        expired = true;
        setStatus(message, 'error');
        setControlStatus('This attempt is closed. Choose Retry verification to keep your pending seats and start a fresh attempt.');
        if (retryForm) retryForm.hidden = false;
        updateControls();
    }

    function updateTimer() {
        const seconds = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
        const holdSeconds = Math.max(0, Math.ceil((holdExpiresAt - Date.now()) / 1000));
        if (timerNode) timerNode.textContent = String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
        if (holdTimerNode) holdTimerNode.textContent = String(Math.floor(holdSeconds / 60)).padStart(2, '0') + ':' + String(holdSeconds % 60).padStart(2, '0');
        if ((seconds === 0 || holdSeconds === 0) && !expired && !sending) {
            expireChallenge(holdSeconds === 0
                ? 'The ten-minute ticket hold expired and its stock is being released.'
                : 'This 30-second verification attempt expired. Your tickets remain pending; choose Retry verification.');
        }
    }

    setInterval(updateTimer, 1000);
    updateTimer();

    function addPoint(x, y) {
        const elapsed = startedAt ? Date.now() - startedAt : 0;
        const point = { x: Math.round(x), y: Math.round(y), t: elapsed };
        if (!points.length || elapsed - points[points.length - 1].t >= 35) points.push(point);
    }

    function beginMovement(x, y) {
        if (sending || expired || !passObject) return false;
        if (!startedAt) {
            startedAt = Date.now();
            points = [];
            addPoint(x, y);
            setStatus('Movement capture started. Place the pass inside the scanner.');
            setControlStatus('Keep moving the pass, then verify its position when it is inside the scanner.');
        }
        return true;
    }

    function currentDistance() {
        if (!passObject) return Infinity;
        return Math.hypot(passObject.x - targetX, passObject.y - targetY);
    }

    function finishMovement() {
        if (!passObject || !startedAt || sending || expired) return;
        addPoint(passObject.x, passObject.y);
        updateControls();
        if (currentDistance() <= 72) {
            setStatus('Pass is inside the scanner. Verify the current position.');
            setControlStatus('The scanner is ready. Press Verify current pass position to submit the server-bound proof.');
        } else {
            setStatus('The pass missed the scanner. Try again with a natural movement.', 'error');
        }
    }

    async function submitProof() {
        if (sending || expired || !startedAt || !passObject) return;
        if (currentDistance() > 72) {
            setStatus('Move the pass inside the scanner before verifying.', 'error');
            return;
        }
        addPoint(passObject.x, passObject.y);
        if (points.length < 4) {
            setStatus('Move the pass a little more before verifying the challenge.', 'error');
            return;
        }

        sending = true;
        updateControls();
        setStatus('Checking the one-time challenge proof…');
        setControlStatus('The server is checking the nonce, movement, timing, and attempt status.');
        try {
            const proofPoints = points.length > 80 ? [points[0], ...points.slice(-79)] : points;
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
            const data = await response.json().catch(() => ({}));
            if (response.status === 410) {
                expireChallenge(data.message || 'This challenge expired. Return to pending tickets to retry.');
                return;
            }
            if (response.status === 429) {
                throw new Error(data.message || 'Too many attempts. Please request a new challenge.');
            }
            if (!response.ok) throw new Error(data.message || 'Verification failed. Try again with a natural movement.');

            setStatus(data.message, 'success');
            setControlStatus('Verification passed. Completing the protected checkout…');
            if (successDialog && typeof successDialog.showModal === 'function') successDialog.showModal();
            else if (successDialog) successDialog.setAttribute('open', 'open');

            const checkoutResponse = await fetch(data.checkout, {
                method: 'POST',
                headers: {
                    'Accept': 'text/html',
                    'X-CSRF-TOKEN': configNode.dataset.csrf
                }
            });
            if (!checkoutResponse.ok) throw new Error('Verification passed, but checkout could not be completed. Return to the cart and try again.');
            window.location.assign(checkoutResponse.url);
        } catch (error) {
            if (successDialog && successDialog.open) successDialog.close();
            sending = false;
            setStatus(error.message || 'Verification failed. Try again.', 'error');
            setControlStatus('You can try again while the challenge timer is active.');
            updateControls();
        }
    }

    function eventToGamePoint(event, canvas) {
        const rect = canvas.getBoundingClientRect();
        return {
            x: Phaser.Math.Clamp(((event.clientX - rect.left) / rect.width) * 640, 0, 640),
            y: Phaser.Math.Clamp(((event.clientY - rect.top) / rect.height) * 360, 0, 360)
        };
    }

    function bindPointerInteraction(canvas) {
        canvas.style.touchAction = 'none';
        let dragging = false;

        canvas.addEventListener('pointerdown', function (event) {
            if (sending || expired || !passObject) return;
            const point = eventToGamePoint(event, canvas);
            const nearPass = Math.abs(point.x - passObject.x) <= 88 && Math.abs(point.y - passObject.y) <= 60;
            if (!nearPass || !beginMovement(point.x, point.y)) return;
            dragging = true;
            activePointerId = event.pointerId;
            if (canvas.setPointerCapture) canvas.setPointerCapture(event.pointerId);
            event.preventDefault();
        }, { passive: false });

        canvas.addEventListener('pointermove', function (event) {
            if (!dragging || event.pointerId !== activePointerId || !movePassTo) return;
            const point = eventToGamePoint(event, canvas);
            movePassTo(point.x, point.y);
            addPoint(point.x, point.y);
            event.preventDefault();
        }, { passive: false });

        function endPointer(event) {
            if (!dragging || event.pointerId !== activePointerId) return;
            dragging = false;
            activePointerId = null;
            finishMovement();
            event.preventDefault();
        }

        canvas.addEventListener('pointerup', endPointer, { passive: false });
        canvas.addEventListener('pointercancel', endPointer, { passive: false });
    }

    function bindAccessibleControls() {
        movementButtons.forEach((button) => button.addEventListener('click', function () {
            if (!movePassTo || sending || expired) return;
            const direction = button.dataset.challengeMove;
            if (!beginMovement(passObject.x, passObject.y)) return;
            const delta = 28;
            const next = {
                x: passObject.x + (direction === 'left' ? -delta : direction === 'right' ? delta : 0),
                y: passObject.y + (direction === 'up' ? -delta : direction === 'down' ? delta : 0)
            };
            movePassTo(next.x, next.y);
            addPoint(passObject.x, passObject.y);
            updateControls();
        }));
        if (verifyPositionButton) verifyPositionButton.addEventListener('click', submitProof);
        updateControls();
    }

    bindAccessibleControls();

    if (!window.Phaser) {
        setStatus('The challenge engine could not load. Check the internet connection and refresh.', 'error');
        setControlStatus('The movement controls are unavailable until the challenge engine loads.');
        return;
    }

    targetX = Number(configNode.dataset.targetX);
    targetY = Number(configNode.dataset.targetY);

    new Phaser.Game({
        type: Phaser.AUTO,
        parent: 'challenge-game',
        width: 640,
        height: 360,
        backgroundColor: '#10231d',
        scene: {
            create: function () {
                const scene = this;
                scene.add.text(24, 22, 'Move the pass into the scanner', { fontFamily: 'Arial', fontSize: '18px', color: '#ffffff' });
                const target = scene.add.rectangle(targetX, targetY, 118, 86, 0x116d4e, 0.32).setStrokeStyle(3, 0xc9f05b);
                scene.add.text(targetX, targetY, 'SCANNER', { fontFamily: 'Arial', fontSize: '13px', color: '#c9f05b' }).setOrigin(0.5);
                scene.tweens.add({ targets: target, alpha: 0.55, duration: 700, yoyo: true, repeat: -1 });

                passObject = scene.add.container(95, 190);
                passObject.add(scene.add.rectangle(0, 0, 126, 72, 0xc9f05b).setStrokeStyle(2, 0xffffff));
                passObject.add(scene.add.text(0, -8, 'VIP PASS', { fontFamily: 'Arial', fontStyle: 'bold', fontSize: '17px', color: '#10231d' }).setOrigin(0.5));
                passObject.add(scene.add.text(0, 15, 'ONE-TIME', { fontFamily: 'Arial', fontSize: '10px', color: '#315a4d' }).setOrigin(0.5));
                movePassTo = function (x, y) {
                    passObject.x = Phaser.Math.Clamp(x, 64, 576);
                    passObject.y = Phaser.Math.Clamp(y, 50, 310);
                };

                const canvas = gameNode.querySelector('canvas');
                if (canvas) bindPointerInteraction(canvas);
                updateControls();
            }
        }
    });
})();
