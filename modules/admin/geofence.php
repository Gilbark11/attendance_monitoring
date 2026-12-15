<?php
/**
 * Geofence Configuration - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Geofence Configuration';

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $action = $_POST['form_action'] ?? '';
        
        if ($action === 'save_geofence') {
            $name = sanitize($_POST['name'] ?? 'Main Campus');
            $latitude = floatval($_POST['latitude'] ?? 0);
            $longitude = floatval($_POST['longitude'] ?? 0);
            $radius = intval($_POST['radius_meters'] ?? DEFAULT_GEOFENCE_RADIUS);
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            
            if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                $error = 'Invalid coordinates. Latitude must be between -90 and 90, longitude between -180 and 180.';
            } elseif ($radius < 10 || $radius > 5000) {
                $error = 'Radius must be between 10 and 5000 meters.';
            } else {
                // Deactivate all other geofences if this one is active
                if ($isActive) {
                    $db->exec("UPDATE geofence_settings SET is_active = 0");
                }
                
                $stmt = $db->prepare("
                    INSERT INTO geofence_settings (name, latitude, longitude, radius_meters, is_active, created_by)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                if ($stmt->execute([$name, $latitude, $longitude, $radius, $isActive, $_SESSION['user_id']])) {
                    logActivity('geofence_created', "Created geofence: $name at ($latitude, $longitude) radius ${radius}m");
                    $message = 'Geofence saved successfully!';
                } else {
                    $error = 'Failed to save geofence.';
                }
            }
        } elseif ($action === 'update_geofence') {
            $geofenceId = intval($_POST['geofence_id'] ?? 0);
            $name = sanitize($_POST['name'] ?? 'Main Campus');
            $latitude = floatval($_POST['latitude'] ?? 0);
            $longitude = floatval($_POST['longitude'] ?? 0);
            $radius = intval($_POST['radius_meters'] ?? DEFAULT_GEOFENCE_RADIUS);
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            
            if ($geofenceId > 0) {
                if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                    $error = 'Invalid coordinates.';
                } elseif ($radius < 10 || $radius > 5000) {
                    $error = 'Radius must be between 10 and 5000 meters.';
                } else {
                    if ($isActive) {
                        $db->exec("UPDATE geofence_settings SET is_active = 0 WHERE id != $geofenceId");
                    }
                    
                    $stmt = $db->prepare("
                        UPDATE geofence_settings 
                        SET name = ?, latitude = ?, longitude = ?, radius_meters = ?, is_active = ?
                        WHERE id = ?
                    ");
                    if ($stmt->execute([$name, $latitude, $longitude, $radius, $isActive, $geofenceId])) {
                        logActivity('geofence_updated', "Updated geofence ID: $geofenceId");
                        $message = 'Geofence updated successfully!';
                    } else {
                        $error = 'Failed to update geofence.';
                    }
                }
            }
        } elseif ($action === 'delete_geofence') {
            $geofenceId = intval($_POST['geofence_id'] ?? 0);
            
            if ($geofenceId > 0) {
                $stmt = $db->prepare("DELETE FROM geofence_settings WHERE id = ?");
                if ($stmt->execute([$geofenceId])) {
                    logActivity('geofence_deleted', "Deleted geofence ID: $geofenceId");
                    $message = 'Geofence deleted!';
                } else {
                    $error = 'Failed to delete geofence.';
                }
            }
        } elseif ($action === 'test_location') {
            $testLat = floatval($_POST['test_latitude'] ?? 0);
            $testLon = floatval($_POST['test_longitude'] ?? 0);
            
            $result = isWithinGeofence($testLat, $testLon);
            if ($result['allowed']) {
                $message = "✅ Location test PASSED: " . $result['message'] . " (Distance: " . $result['distance'] . "m)";
            } else {
                $error = "❌ Location test FAILED: " . $result['message'] . " (Distance: " . $result['distance'] . "m, Max: " . $result['radius'] . "m)";
            }
        }
    }
}

// Get geofences
$stmt = $db->query("
    SELECT g.*, u.first_name, u.last_name 
    FROM geofence_settings g
    LEFT JOIN users u ON g.created_by = u.id
    ORDER BY g.is_active DESC, g.created_at DESC
");
$geofences = $stmt->fetchAll();

// Get active geofence for testing
$activeGeofence = getActiveGeofence();

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>css/style.css" rel="stylesheet">
    <!-- Leaflet for map -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <style>
        #map { height: 400px; border-radius: 0.5rem; }
        .leaflet-container { font-family: inherit; }
        .geofence-circle { fill-opacity: 0.1; stroke-width: 2; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/navbar.php'; ?>
    
    <main class="main-content" style="min-height: calc(100vh - 76px);">
        <div class="container-fluid py-4">
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">Geofence Configuration</h1>
                    <p class="text-muted mb-0">Set authorized location boundaries for attendance scanning</p>
                </div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addGeofenceModal">
                    <i class="bi bi-plus-circle me-1"></i>Add Geofence
                </button>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <div class="row g-4">
                <!-- Map View -->
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-map me-2"></i>Geofence Map</h5>
                            <div class="btn-group btn-group-sm">
                                <button class="btn btn-outline-primary" onclick="getCurrentLocation()">
                                    <i class="bi bi-geo-alt me-1"></i>My Location
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div id="map"></div>
                        </div>
                        <div class="card-footer bg-light">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label visually-hidden">Test Latitude</label>
                                    <input type="text" class="form-control form-control-sm" id="testLat" placeholder="Latitude" readonly>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label visually-hidden">Test Longitude</label>
                                    <input type="text" class="form-control form-control-sm" id="testLon" placeholder="Longitude" readonly>
                                </div>
                                <div class="col-md-4">
                                    <form method="POST" class="d-flex">
                                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="form_action" value="test_location">
                                        <input type="hidden" name="test_latitude" id="testLatHidden">
                                        <input type="hidden" name="test_longitude" id="testLonHidden">
                                        <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                                            <i class="bi bi-check-circle me-1"></i>Test Location
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Geofence List & Form -->
                <div class="col-xl-4">
                    <!-- Active Geofence Status -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-shield-check me-2"></i>Active Geofence</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($activeGeofence): ?>
                                <div class="d-flex align-items-center mb-3">
                                    <div class="bg-success-light rounded-circle p-3 me-3">
                                        <i class="bi bi-geo-alt-fill text-success fs-4"></i>
                                    </div>
                                    <div>
                                        <h6 class="mb-1"><?php echo htmlspecialchars($activeGeofence['name']); ?></h6>
                                        <small class="text-muted">
                                            <?php echo $activeGeofence['latitude']; ?>, <?php echo $activeGeofence['longitude']; ?>
                                            • Radius: <?php echo $activeGeofence['radius_meters']; ?>m
                                        </small>
                                    </div>
                                </div>
                                <div class="progress mb-2" style="height: 6px;">
                                    <div class="progress-bar bg-success" style="width: 100%"></div>
                                </div>
                                <small class="text-success">Geofence is active and enforcing location checks</small>
                            <?php else: ?>
                                <div class="text-center py-3">
                                    <i class="bi bi-shield-exclamation text-warning fs-1"></i>
                                    <h6 class="mt-2">No Active Geofence</h6>
                                    <p class="text-muted small">Students can scan QR codes from any location</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Geofence List -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>All Geofences</h5>
                        </div>
                        <div class="card-body p-0">
                            <?php if ($geofences): ?>
                                <div class="list-group list-group-flush">
                                    <?php foreach ($geofences as $gf): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div class="flex-grow-1">
                                                    <div class="d-flex align-items-center">
                                                        <span class="badge bg-<?php echo $gf['is_active'] ? 'success' : 'secondary'; ?> me-2">
                                                            <?php echo $gf['is_active'] ? 'Active' : 'Inactive'; ?>
                                                        </span>
                                                        <strong><?php echo htmlspecialchars($gf['name']); ?></strong>
                                                    </div>
                                                    <small class="text-muted d-block">
                                                        <?php echo $gf['latitude']; ?>, <?php echo $gf['longitude']; ?>
                                                        • <?php echo $gf['radius_meters']; ?>m radius
                                                    </small>
                                                    <small class="text-muted">
                                                        By <?php echo htmlspecialchars(($gf['first_name'] ?? '') . ' ' . ($gf['last_name'] ?? '')); ?>
                                                        • <?php echo date('M d, Y', strtotime($gf['created_at'])); ?>
                                                    </small>
                                                </div>
                                                <div class="btn-group btn-group-sm ms-2">
                                                    <button type="button" class="btn btn-outline-primary edit-geofence"
                                                            data-id="<?php echo $gf['id']; ?>"
                                                            data-name="<?php echo htmlspecialchars($gf['name']); ?>"
                                                            data-lat="<?php echo $gf['latitude']; ?>"
                                                            data-lon="<?php echo $gf['longitude']; ?>"
                                                            data-radius="<?php echo $gf['radius_meters']; ?>"
                                                            data-active="<?php echo $gf['is_active']; ?>"
                                                            title="Edit">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <?php if (!$gf['is_active']): ?>
                                                        <form method="POST" class="d-inline" onsubmit="return confirm('Activate this geofence? It will deactivate all others.');">
                                                            <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                                            <input type="hidden" name="form_action" value="update_geofence">
                                                            <input type="hidden" name="geofence_id" value="<?php echo $gf['id']; ?>">
                                                            <input type="hidden" name="name" value="<?php echo htmlspecialchars($gf['name']); ?>">
                                                            <input type="hidden" name="latitude" value="<?php echo $gf['latitude']; ?>">
                                                            <input type="hidden" name="longitude" value="<?php echo $gf['longitude']; ?>">
                                                            <input type="hidden" name="radius_meters" value="<?php echo $gf['radius_meters']; ?>">
                                                            <input type="hidden" name="is_active" value="1">
                                                            <button type="submit" class="btn btn-outline-success" title="Activate">
                                                                <i class="bi bi-check-circle"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this geofence?');">
                                                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                                        <input type="hidden" name="form_action" value="delete_geofence">
                                                        <input type="hidden" name="geofence_id" value="<?php echo $gf['id']; ?>">
                                                        <button type="submit" class="btn btn-outline-danger" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <div class="empty-state">
                                        <i class="bi bi-geo"></i>
                                        <h6>No geofences configured</h6>
                                        <p class="text-muted small">Create your first geofence to enable location-based attendance</p>
                                        <button class="btn btn-primary btn-sm mt-2" data-bs-toggle="modal" data-bs-target="#addGeofenceModal">
                                            <i class="bi bi-plus me-1"></i>Add Geofence
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <!-- Add Geofence Modal -->
    <div class="modal fade" id="addGeofenceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" id="addGeofenceForm">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="save_geofence">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i>Add New Geofence</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="name" value="Main Campus" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Radius (meters) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="radius_meters" value="<?php echo DEFAULT_GEOFENCE_RADIUS; ?>" min="10" max="5000" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Latitude <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="latitude" id="addLat" step="0.00000001" required placeholder="e.g., 14.5995">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Longitude <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="longitude" id="addLon" step="0.00000001" required placeholder="e.g., 120.9842">
                            </div>
                        </div>
                        <hr>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="addActive" checked>
                                <label class="form-check-label" for="addActive">Set as active geofence (only one can be active)</label>
                            </div>
                        </div>
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle me-2"></i>
                            <small>Click on the map to set coordinates, or use "My Location" button to get current position.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Geofence</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit Geofence Modal -->
    <div class="modal fade" id="editGeofenceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" id="editGeofenceForm">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="update_geofence">
                    <input type="hidden" name="geofence_id" id="editGeofenceId">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Edit Geofence</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="name" id="editName" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Radius (meters) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="radius_meters" id="editRadius" min="10" max="5000" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Latitude <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="latitude" id="editLat" step="0.00000001" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Longitude <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="longitude" id="editLon" step="0.00000001" required>
                            </div>
                        </div>
                        <hr>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="editActive">
                                <label class="form-check-label" for="editActive">Set as active geofence</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update Geofence</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <script>
    // Initialize map
    let map;
    let geofenceCircle = null;
    let clickMarker = null;
    
    function initMap() {
        // Default to Manila if no active geofence
        const defaultLat = <?php echo $activeGeofence ? $activeGeofence['latitude'] : '14.5995'; ?>;
        const defaultLon = <?php echo $activeGeofence ? $activeGeofence['longitude'] : '120.9842'; ?>;
        const defaultRadius = <?php echo $activeGeofence ? $activeGeofence['radius_meters'] : DEFAULT_GEOFENCE_RADIUS; ?>;
        
        map = L.map('map').setView([defaultLat, defaultLon], 16);
        
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(map);
        
        // Draw active geofence
        if (<?php echo $activeGeofence ? 'true' : 'false'; ?>) {
            drawGeofence(defaultLat, defaultLon, defaultRadius);
        }
        
        // Click to set coordinates
        map.on('click', function(e) {
            setCoordinates(e.latlng.lat, e.latlng.lng);
        });
    }
    
    function drawGeofence(lat, lon, radius) {
        if (geofenceCircle) {
            map.removeLayer(geofenceCircle);
        }
        geofenceCircle = L.circle([lat, lon], {
            radius: radius,
            color: '#2563eb',
            fillColor: '#2563eb',
            fillOpacity: 0.1,
            weight: 2
        }).addTo(map);
        
        // Center marker
        if (clickMarker) {
            map.removeLayer(clickMarker);
        }
        clickMarker = L.marker([lat, lon], {
            icon: L.divIcon({
                className: 'custom-marker',
                html: '<div style="background:#2563eb;width:20px;height:20px;border-radius:50%;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,0.3)"></div>',
                iconSize: [20, 20],
                iconAnchor: [10, 10]
            })
        }).addTo(map);
    }
    
    function setCoordinates(lat, lon) {
        // Update form fields
        const addLat = document.getElementById('addLat');
        const addLon = document.getElementById('addLon');
        const editLat = document.getElementById('editLat');
        const editLon = document.getElementById('editLon');
        const testLat = document.getElementById('testLat');
        const testLon = document.getElementById('testLon');
        const testLatHidden = document.getElementById('testLatHidden');
        const testLonHidden = document.getElementById('testLonHidden');
        
        const latStr = lat.toFixed(8);
        const lonStr = lon.toFixed(8);
        
        if (addLat) addLat.value = latStr;
        if (addLon) addLon.value = lonStr;
        if (editLat) editLat.value = latStr;
        if (editLon) editLon.value = lonStr;
        if (testLat) testLat.value = latStr;
        if (testLon) testLon.value = lonStr;
        if (testLatHidden) testLatHidden.value = latStr;
        if (testLonHidden) testLonHidden.value = lonStr;
        
        // Update map
        const radius = parseInt(document.getElementById('addRadius')?.value || 
                               document.getElementById('editRadius')?.value || 
                               <?php echo $activeGeofence ? $activeGeofence['radius_meters'] : DEFAULT_GEOFENCE_RADIUS; ?>);
        drawGeofence(lat, lon, radius);
        
        APP.toast('Coordinates updated: ' + latStr + ', ' + lonStr, 'info');
    }
    
    function getCurrentLocation() {
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                position => {
                    setCoordinates(position.coords.latitude, position.coords.longitude);
                    map.setView([position.coords.latitude, position.coords.longitude], 18);
                },
                error => {
                    APP.toast('Unable to get location: ' + error.message, 'warning');
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        } else {
            APP.toast('Geolocation not supported', 'danger');
        }
    }
    
    // Edit geofence modal
    document.querySelectorAll('.edit-geofence').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('editGeofenceId').value = this.dataset.id;
            document.getElementById('editName').value = this.dataset.name;
            document.getElementById('editLat').value = this.dataset.lat;
            document.getElementById('editLon').value = this.dataset.lon;
            document.getElementById('editRadius').value = this.dataset.radius;
            document.getElementById('editActive').checked = this.dataset.active === '1';
            
            // Update map preview
            drawGeofence(parseFloat(this.dataset.lat), parseFloat(this.dataset.lon), parseInt(this.dataset.radius));
            map.setView([parseFloat(this.dataset.lat), parseFloat(this.dataset.lon)], 16);
            
            new bootstrap.Modal(document.getElementById('editGeofenceModal')).show();
        });
    });
    
    // Radius change updates map
    ['addRadius', 'editRadius'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', function() {
                const lat = parseFloat(document.getElementById(id.replace('Radius', 'Lat'))?.value) || 
                           <?php echo $activeGeofence ? $activeGeofence['latitude'] : '14.5995'; ?>;
                const lon = parseFloat(document.getElementById(id.replace('Radius', 'Lon'))?.value) || 
                           <?php echo $activeGeofence ? $activeGeofence['longitude'] : '120.9842'; ?>;
                drawGeofence(lat, lon, parseInt(this.value) || 100);
            });
        }
    });
    
    // Initialize map when page loads
    document.addEventListener('DOMContentLoaded', initMap);
    </script>
</body>
</html>
