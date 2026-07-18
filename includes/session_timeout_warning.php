<?php
// This file must be included after session_start() and after the user is authenticated
// It sets up the session timeout warning modal and JavaScript.
// We'll define the timeout duration in seconds from PHP's config.
$session_lifetime = 1800; // 30 minutes
$warning_time = 60; // Show warning 60 seconds before timeout
?>
<!-- Session Timeout Warning Modal -->
<div class="modal fade" id="sessionTimeoutModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: #c9222c; color: white;">
                <h5 class="modal-title"><i class="bi bi-clock-history me-2"></i>Session Expiring Soon</h5>
            </div>
            <div class="modal-body text-center py-4">
                <i class="bi bi-exclamation-triangle-fill text-warning" style="font-size: 3rem;"></i>
                <h5 class="mt-3">Your session will expire in <strong id="sessionCountdown">60</strong> seconds.</h5>
                <p class="text-muted">Click "Stay Logged In" to continue working.</p>
            </div>
            <div class="modal-footer justify-content-center" style="border-top: none;">
                <button type="button" class="btn btn-danger" id="extendSessionBtn">
                    <i class="bi bi-arrow-repeat"></i> Stay Logged In
                </button>
                <button type="button" class="btn btn-secondary" id="logoutNowBtn">
                    <i class="bi bi-box-arrow-right"></i> Log Out Now
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    // Session timeout warning
    (function() {
        const sessionLifetime = <?= $session_lifetime ?>; // seconds
        const warningTime = <?= $warning_time ?>; // seconds before timeout to show warning
        let remaining = sessionLifetime;
        let warningShown = false;
        let countdownInterval = null;

        function updateCountdownDisplay(seconds) {
            const countdownEl = document.getElementById('sessionCountdown');
            if (countdownEl) {
                countdownEl.textContent = seconds;
            }
        }

        function showModal() {
            const modal = new bootstrap.Modal(document.getElementById('sessionTimeoutModal'), {
                backdrop: 'static',
                keyboard: false
            });
            modal.show();
            warningShown = true;

            // Start countdown in modal
            let remainingSeconds = warningTime;
            updateCountdownDisplay(remainingSeconds);
            if (countdownInterval) clearInterval(countdownInterval);
            countdownInterval = setInterval(function() {
                remainingSeconds--;
                updateCountdownDisplay(remainingSeconds);
                if (remainingSeconds <= 0) {
                    clearInterval(countdownInterval);
                    // Auto-logout after countdown ends
                    window.location.href = '../logout.php?timeout=1';
                }
            }, 1000);
        }

        // Extend session
        document.getElementById('extendSessionBtn').addEventListener('click', function() {
            // Send AJAX request to extend session
            fetch('../includes/extend_session.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Reset remaining time
                        remaining = sessionLifetime;
                        // Hide modal
                        const modalEl = document.getElementById('sessionTimeoutModal');
                        const modalInstance = bootstrap.Modal.getInstance(modalEl);
                        if (modalInstance) modalInstance.hide();
                        warningShown = false;
                        if (countdownInterval) clearInterval(countdownInterval);
                    } else {
                        alert('Session could not be extended. Please log in again.');
                    }
                })
                .catch(() => {
                    alert('Error extending session. Please log in again.');
                });
        });

        // Logout now
        document.getElementById('logoutNowBtn').addEventListener('click', function() {
            window.location.href = '../logout.php';
        });

        // Update remaining time every second
        setInterval(function() {
            remaining--;
            if (remaining <= warningTime && !warningShown) {
                showModal();
            }
            // If remaining <= 0, the session is expired; but the server-side will handle it.
            // However, we can also redirect if it reaches 0 without modal.
            if (remaining <= 0) {
                window.location.href = '../logout.php?timeout=1';
            }
        }, 1000);
    })();
</script>