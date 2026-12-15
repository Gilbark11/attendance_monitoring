<?php
/**
 * Student Attendance - QR Code Scanner
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('student');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Scan QR Code';

$studentId = $_SESSION['user_id'];
$today = date('Y-m-d');

// Check today's attendance status
$stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? AND date = ?");
$stmt->execute([$studentId, $today]);
$todayAttendance = $stmt->fetch();

// Get active QR codes
$stmt = $db->prepare("SELECT * FROM qr_codes WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY type");
$stmt->execute();
$activeQRCodes = $stmt->fetchAll();

// Get geofence for display
$geofence = getActiveGeofence();

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title><?php echo $pageTitle; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>css/style.css" rel="stylesheet">
    <style>
        .scanner-container {
            position: relative;
            width: 100%;
            max-width: 400px;
            margin: 0 auto;
            background: #000;
            border-radius: var(--border-radius);
            overflow: hidden;
        }
        .scanner-container video {
            width: 100%;
            height: auto;
            display: block;
            transform: rotateY(180deg); /* Mirror for front camera */
        }
        .scanner-overlay {
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
        }
        .qr-frame {
            width: 80%;
            aspect-ratio: 1;
            max-width: 280px;
            border: 3px solid var(--primary-color);
            border-radius: 1rem;
            position: relative;
            box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.5);
        }
        .qr-frame::before,
        .qr-frame::after {
            content: '';
            position: absolute;
            width: 30px;
            height: 30px;
            border: 3px solid var(--primary-color);
        }
        .qr-frame::before { top: -3px; left: -3px; border-right: none; border-bottom: none; border-radius: 1rem 0 0 0; }
        .qr-frame::after { bottom: -3px; right: -3px; border-left: none; border-top: none; border-radius: 0 0 1rem 0; }
        .scanner-line {
            position: absolute;
            top: 10%; left: 10%; right: 10%;
            height: 2px;
            background: linear-gradient(90deg, transparent, var(--primary-color), transparent);
            animation: scan 2s linear infinite;
        }
        @keyframes scan {
            0% { top: 10%; opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { top: 90%; opacity: 0; }
        }
        .scan-result {
            position: absolute;
            bottom: -60px;
            left: 0; right: 0;
            text-align: center;
            color: white;
            font-size: 0.875rem;
            text-shadow: 0 1px 3px rgba(0,0,0,0.5);
        }
        .manual-entry { display: none; }
        .manual-entry.show { display: block; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/navbar.php'; ?>
    
    <main class="main-content" style="min-height: calc(100vh - 76px);">
        <div class="container-fluid py-4">
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">Scan QR Code</h1>
                    <p class="text-muted mb-0">Scan the QR code to record your time in/out</p>
                </div>
            </div>
            
            <!-- Today's Status -->
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="card border-<?php echo $todayAttendance && $todayAttendance['time_in'] ? 'primary' : 'secondary'; ?>">
                        <div class="card-body text-center py-3">
                            <div class="text-muted small">TIME IN</div>
                            <div class="fw-bold fs-3"><?php echo $todayAttendance && $todayAttendance['time_in'] ? date('h:i A', strtotime($todayAttendance['time_in'])) : '—'; ?></div>
                            <?php if ($todayAttendance && $todayAttendance['time_in'] && $todayAttendance['status'] === 'late'): ?>
                                <span class="badge bg-warning mt-1">Late</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card border-<?php echo $todayAttendance && $todayAttendance['time_out'] ? 'success' : 'secondary'; ?>">
                        <div class="card-body text-center py-3">
                            <div class="text-muted small">TIME OUT</div>
                            <div class="fw-bold fs-3"><?php echo $todayAttendance && $todayAttendance['time_out'] ? date('h:i A', strtotime($todayAttendance['time_out'])) : '—'; ?></div>
                            <?php if ($todayAttendance && $todayAttendance['time_out'] && $todayAttendance['status'] === 'early_leave'): ?>
                                <span class="badge bg-info mt-1">Early</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row g-4">
                <!-- QR Scanner -->
                <div class="col-lg-7">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-camera-video me-2"></i>QR Scanner</h5>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="useManualEntry" onchange="toggleManualEntry(this)">
                                <label class="form-check-label small" for="useManualEntry">Manual Entry</label>
                            </div>
                        </div>
                        <div class="card-body">
                            <!-- Camera Scanner -->
                            <div id="cameraScanner" class="text-center">
                                <div class="scanner-container" id="scannerContainer">
                                    <video id="scannerVideo" playsinline muted></video>
                                    <div class="scanner-overlay">
                                        <div class="qr-frame">
                                            <div class="scanner-line"></div>
                                        </div>
                                    </div>
                                    <div class="scan-result" id="scanResult"></div>
                                </div>
                                <div class="mt-3">
                                    <button type="button" class="btn btn-primary" id="startScanner" onclick="startScanner()">
                                        <i class="bi bi-camera-video me-1"></i>Start Scanner
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary ms-2" id="stopScanner" onclick="stopScanner()" disabled>
                                        <i class="bi bi-camera-video-off me-1"></i>Stop
                                    </button>
                                    <button type="button" class="btn btn-outline-danger ms-2" id="switchCamera" onclick="switchCamera()">
                                        <i class="bi bi-camera-reels me-1"></i>Switch
                                    </button>
                                </div>
                                <div class="mt-3 text-muted small">
                                    <div id="scannerStatus">Click "Start Scanner" to begin</div>
                                    <div id="locationStatus" class="mt-1"></div>
                                </div>
                            </div>
                            
                            <!-- Manual Entry -->
                            <div id="manualEntry" class="manual-entry">
                                <form id="manualForm" novalidate>
                                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                    <div class="mb-3">
                                        <label class="form-label">QR Code <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" name="qr_code" id="manualQrCode" placeholder="Enter or paste QR code" required>
                                            <button type="button" class="btn btn-outline-secondary" onclick="pasteFromClipboard()">
                                                <i class="bi bi-clipboard"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Type <span class="text-danger">*</span></label>
                                        <select class="form-select" name="type" id="manualType" required>
                                            <option value="time_in">Time In</option>
                                            <option value="time_out">Time Out</option>
                                        </select>
                                    </div>
                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-primary" id="manualSubmit">
                                            <i class="bi bi-send me-1"></i>Submit Attendance
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Geofence Info -->
                    <?php if ($geofence): ?>
                        <div class="card mt-4">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-geo-alt me-2"></i>Authorized Location</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 text-center">
                                    <div class="col-4">
                                        <div class="fw-bold"><?php echo $geofence['radius_meters']; ?>m</div>
                                        <div class="text-muted small">Radius</div>
                                    </div>
                                    <div class="col-4">
                                        <div class="fw-bold"><?php echo $geofence['latitude']; ?></div>
                                        <div class="text-muted small">Latitude</div>
                                    </div>
                                    <div class="col-4">
                                        <div class="fw-bold"><?php echo $geofence['longitude']; ?></div>
                                        <div class="text-muted small">Longitude</div>
                                    </div>
                                </div>
                                <div class="text-center mt-3">
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="getCurrentLocation()">
                                        <i class="bi bi-geo-alt me-1"></i>Check My Location
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Available QR Codes -->
                <div class="col-lg-5">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-qr-code me-2"></i>Available QR Codes</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($activeQRCodes): ?>
                                <div class="accordion" id="qrAccordion">
                                    <?php foreach ($activeQRCodes as $index => $qr): ?>
                                        <div class="accordion-item border-<?php echo $qr['type'] === 'time_in' ? 'primary' : 'success'; ?>">
                                            <h2 class="accordion-header">
                                                <button class="accordion-button <?php echo $index > 0 ? 'collapsed' : ''; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#qrCollapse<?php echo $qr['id']; ?>">
                                                    <div class="d-flex align-items-center w-100">
                                                        <span class="badge bg-<?php echo $qr['type'] === 'time_in' ? 'primary' : 'success'; ?> me-3">
                                                            <i class="bi bi-<?php echo $qr['type'] === 'time_in' ? 'box-arrow-in-right' : 'box-arrow-right'; ?>"></i>
                                                        </span>
                                                        <div>
                                                            <div class="fw-medium"><?php echo ucfirst(str_replace('_', ' ', $qr['type'])); ?></div>
                                                            <small class="text-muted">Expires: <?php echo $qr['expires_at'] ? date('M d, Y H:i', strtotime($qr['expires_at'])) : 'Never'; ?></small>
                                                        </div>
                                                    </div>
                                                </button>
                                            </h2>
                                            <div id="qrCollapse<?php echo $qr['id']; ?>" class="accordion-collapse collapse <?php echo $index === 0 ? 'show' : ''; ?>" data-bs-parent="#qrAccordion">
                                                <div class="accordion-body text-center">
                                                    <div id="qrDisplay<?php echo $qr['id']; ?>" class="mb-3"></div>
                                                    <code class="small d-block mb-2" style="word-break: break-all;"><?php echo $qr['code']; ?></code>
                                                    <button class="btn btn-sm btn-outline-<?php echo $qr['type'] === 'time_in' ? 'primary' : 'success'; ?> copy-qr-btn" data-code="<?php echo $qr['code']; ?>">
                                                        <i class="bi bi-clipboard me-1"></i>Copy Code
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="bi bi-qr-code text-muted" style="font-size: 3rem;"></i>
                                    <p class="mt-3 text-muted">No active QR codes available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <!-- HTML5 QR Code Scanner -->
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <script>
    let html5QrcodeScanner = null;
    let currentCameraId = null;
    let cameras = [];
    let isScanning = false;
    
    // Generate QR code displays
    document.addEventListener('DOMContentLoaded', function() {
        // Accordion QR codes
        document.querySelectorAll('[id^="qrDisplay"]').forEach(el => {
            const qrId = el.id.replace('qrDisplay', '');
            const btn = document.querySelector(`.copy-qr-btn[data-code*="${document.querySelector(`#qrCollapse${qrId} code`).textContent.substring(0,16)}"]`);
            // Find the code from accordion
            const codeText = el.closest('.accordion-item').querySelector('code').textContent;
            new QRCode(el, {
                text: codeText,
                width: 150,
                height: 150,
                colorDark: '#2563eb',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        });
        
        // Copy buttons
        document.querySelectorAll('.copy-qr-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                navigator.clipboard.writeText(this.dataset.code).then(() => {
                    APP.toast('QR code copied!', 'success');
                });
            });
        });
    });
    
    function toggleManualEntry(checkbox) {
        const cameraScanner = document.getElementById('cameraScanner');
        const manualEntry = document.getElementById('manualEntry');
        
        if (checkbox.checked) {
            cameraScanner.classList.add('d-none');
            manualEntry.classList.add('show');
            stopScanner();
        } else {
            cameraScanner.classList.remove('d-none');
            manualEntry.classList.remove('show');
        }
    }
    
    async function startScanner() {
        const video = document.getElementById('scannerVideo');
        const status = document.getElementById('scannerStatus');
        const startBtn = document.getElementById('startScanner');
        const stopBtn = document.getElementById('stopScanner');
        const switchBtn = document.getElementById('switchCamera');
        
        try {
            // Get cameras
            const devices = await navigator.mediaDevices.enumerateDevices();
            cameras = devices.filter(d => d.kind === 'videoinput');
            
            if (cameras.length === 0) {
                throw new Error('No camera found');
            }
            
            // Prefer back camera (environment)
            currentCameraId = cameras.find(c => c.label.toLowerCase().includes('back') || c.label.toLowerCase().includes('environment'))?.deviceId 
                            || cameras[0].deviceId;
            
            const constraints = {
                video: {
                    deviceId: { exact: currentCameraId },
                    facingMode: 'environment',
                    width: { ideal: 1280 },
                    height: { ideal: 720 }
                }
            };
            
            const stream = await navigator.mediaDevices.getUserMedia(constraints);
            video.srcObject = stream;
            
            await video.play();
            
            // Initialize HTML5 QR Code Scanner
            html5QrcodeScanner = new Html5QrcodeScanner(
                'scannerContainer',
                { fps: 10, qrbox: { width: 250, height: 250 } },
                false
            );
            
            html5QrcodeScanner.render(onScanSuccess, onScanFailure);
            
            isScanning = true;
            startBtn.disabled = true;
            stopBtn.disabled = false;
            switchBtn.disabled = cameras.length <= 1;
            status.textContent = 'Scanner active - Point camera at QR code';
            status.className = 'text-success';
            
        } catch (err) {
            console.error('Scanner error:', err);
            status.textContent = 'Error: ' + err.message;
            status.className = 'text-danger';
            APP.toast('Failed to start scanner: ' + err.message, 'danger');
        }
    }
    
    function stopScanner() {
        const video = document.getElementById('scannerVideo');
        const status = document.getElementById('scannerStatus');
        const startBtn = document.getElementById('startScanner');
        const stopBtn = document.getElementById('stopScanner');
        const switchBtn = document.getElementById('switchCamera');
        
        if (html5QrcodeScanner) {
            html5QrcodeScanner.clear().catch(console.error);
            html5QrcodeScanner = null;
        }
        
        if (video.srcObject) {
            video.srcObject.getTracks().forEach(track => track.stop());
            video.srcObject = null;
        }
        
        isScanning = false;
        startBtn.disabled = false;
        stopBtn.disabled = true;
        switchBtn.disabled = true;
        status.textContent = 'Scanner stopped';
        status.className = 'text-muted';
    }
    
    async function switchCamera() {
        if (cameras.length <= 1) return;
        
        const currentIndex = cameras.findIndex(c => c.deviceId === currentCameraId);
        const nextIndex = (currentIndex + 1) % cameras.length;
        currentCameraId = cameras[nextIndex].deviceId;
        
        if (isScanning) {
            stopScanner();
            await new Promise(r => setTimeout(r, 500));
            startScanner();
        }
    }
    
    function onScanSuccess(decodedText, decodedResult) {
        // Prevent multiple scans
        if (!isScanning) return;
        
        document.getElementById('scanResult').textContent = 'QR Detected: ' + decodedText.substring(0, 30) + '...';
        document.getElementById('scanResult').className = 'scan-result text-success';
        
        // Determine type from QR code or ask user
        // For now, we'll check if time_in exists today
        fetch('<?php echo BASE_URL; ?>modules/api/check_attendance_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ student_id: <?php echo $studentId; ?> })
        })
        .then(r => r.json())
        .then(data => {
            const type = data.has_timed_in ? 'time_out' : 'time_in';
            submitAttendance(decodedText, type);
        })
        .catch(() => {
            // Default to time_in
            submitAttendance(decodedText, 'time_in');
        });
    }
    
    function onScanFailure(error) {
        // Ignore scan failures (continuous scanning)
    }
    
    function submitAttendance(qrCode, type) {
        const status = document.getElementById('scannerStatus');
        status.textContent = 'Processing...';
        status.className = 'text-warning';
        
        // Get location first
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                position => {
                    sendAttendanceRequest(qrCode, type, position.coords.latitude, position.coords.longitude, position.coords.accuracy);
                },
                error => {
                    status.textContent = 'Location required: ' + error.message;
                    status.className = 'text-danger';
                    APP.toast('Location access is required for attendance', 'danger');
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        } else {
            status.textContent = 'Geolocation not supported';
            status.className = 'text-danger';
            APP.toast('Geolocation not supported', 'danger');
        }
    }
    
    function sendAttendanceRequest(qrCode, type, latitude, longitude, accuracy) {
        fetch('<?php echo BASE_URL; ?>modules/api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ qr_code: qrCode, type: type, latitude: latitude, longitude: longitude, accuracy: accuracy })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                APP.toast(data.message, 'success');
                document.getElementById('scanResult').textContent = '✓ ' + data.message;
                document.getElementById('scanResult').className = 'scan-result text-success';
                
                // Stop scanner and reload page after delay
                stopScanner();
                setTimeout(() => location.reload(), 2000);
            } else {
                APP.toast(data.message, 'danger');
                document.getElementById('scanResult').textContent = '✗ ' + data.message;
                document.getElementById('scanResult').className = 'scan-result text-danger';
                status.textContent = 'Scan failed - Try again';
                status.className = 'text-danger';
            }
        })
        .catch(err => {
            console.error(err);
            APP.toast('Server error', 'danger');
        });
    }
    
    // Manual form submission
    document.getElementById('manualForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const qrCode = document.getElementById('manualQrCode').value.trim();
        const type = document.getElementById('manualType').value;
        const submitBtn = document.getElementById('manualSubmit');
        
        if (!qrCode) {
            APP.toast('Please enter a QR code', 'warning');
            return;
        }
        
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Processing...';
        
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                position => {
                    sendAttendanceRequest(qrCode, type, position.coords.latitude, position.coords.longitude, position.coords.accuracy)
                        .finally(() => {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = '<i class="bi bi-send me-1"></i>Submit Attendance';
                        });
                },
                error => {
                    APP.toast('Location required: ' + error.message, 'danger');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<i class="bi bi-send me-1"></i>Submit Attendance';
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        } else {
            APP.toast('Geolocation not supported', 'danger');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="bi bi-send me-1"></i>Submit Attendance';
        }
    });
    
    async function pasteFromClipboard() {
        try {
            const text = await navigator.clipboard.readText();
            document.getElementById('manualQrCode').value = text;
            APP.toast('Pasted from clipboard', 'success');
        } catch (err) {
            APP.toast('Clipboard access denied', 'warning');
        }
    }
    
    function getCurrentLocation() {
        const status = document.getElementById('locationStatus') || document.getElementById('scannerStatus');
        status.textContent = 'Getting location...';
        status.className = 'text-warning';
        
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                position => {
                    const lat = position.coords.latitude;
                    const lon = position.coords.longitude;
                    
                    fetch('<?php echo BASE_URL; ?>modules/api/geofence.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ latitude: lat, longitude: lon })
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.allowed) {
                            status.textContent = '✓ Within authorized area (' + data.distance + 'm from center)';
                            status.className = 'text-success';
                            APP.toast('Location verified! You are within the authorized area.', 'success');
                        } else {
                            status.textContent = '✗ Outside authorized area (' + data.distance + 'm from center, max: ' + data.radius + 'm)';
                            status.className = 'text-danger';
                            APP.toast(data.message, 'danger');
                        }
                    });
                },
                error => {
                    status.textContent = 'Location error: ' + error.message;
                    status.className = 'text-danger';
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        } else {
            status.textContent = 'Geolocation not supported';
            status.className = 'text-danger';
        }
    }
    
    // Cleanup on page unload
    window.addEventListener('beforeunload', stopScanner);
    </script>
</body>
</html>
