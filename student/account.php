<?php
require_once '../config/session_check.php';
if (!isStudent()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';

$user_id = $_SESSION['user_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check if this is a profile picture only update
    if (isset($_POST['profile_picture_only']) && $_POST['profile_picture_only'] === 'true') {
        // Handle profile picture only update
        if (isset($_POST['profile_picture']) && !empty($_POST['profile_picture'])) {
            $profile_picture = $conn->real_escape_string($_POST['profile_picture']);
            
            // Security check
            $expectedPattern = '/^uploads\/profiles\/profile_' . $user_id . '_.+\.(jpg|jpeg|png|gif|webp)$/i';
            if (preg_match($expectedPattern, $profile_picture) && file_exists('../' . $profile_picture)) {
                $stmt = $conn->prepare("UPDATE users SET profile_picture = ?, updated_at = NOW() WHERE user_id = ?");
                $stmt->bind_param("si", $profile_picture, $user_id);
                
                if ($stmt->execute()) {
                    $_SESSION['profile_picture'] = $profile_picture;
                    echo json_encode(['status' => 'success', 'message' => 'Profile picture updated successfully!']);
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Failed to update profile picture.']);
                }
                $stmt->close();
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Invalid profile picture.']);
            }
        }
        exit();
    }
    
    // Regular profile update
    $first_name = $conn->real_escape_string(trim($_POST['first_name']));
    $last_name = $conn->real_escape_string(trim($_POST['last_name']));
    $contact_number = $conn->real_escape_string(trim($_POST['contact_number']));
    
    if (!preg_match('/^09\d{9}$/', $contact_number)) {
        echo json_encode(['status' => 'error', 'message' => 'Please enter a valid 11-digit Philippine mobile number starting with 09.']);
        exit();
    }
    
    // Handle profile picture
    $profile_picture = null;
    if (isset($_POST['profile_picture']) && !empty($_POST['profile_picture'])) {
        $profile_picture = $conn->real_escape_string($_POST['profile_picture']);
        
        // Security check: verify the uploaded file belongs to this user and is in profiles directory
        $expectedPattern = '/^uploads\/profiles\/profile_' . $user_id . '_.+\.(jpg|jpeg|png|gif|webp)$/i';
        if (!preg_match($expectedPattern, $profile_picture) || !file_exists('../' . $profile_picture)) {
            $profile_picture = null;
        }
    }
    
    $conn->begin_transaction();
    
    try {
        if ($profile_picture) {
            $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, contact_number = ?, profile_picture = ?, updated_at = NOW() WHERE user_id = ?");
            $stmt->bind_param("ssssi", $first_name, $last_name, $contact_number, $profile_picture, $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, contact_number = ?, updated_at = NOW() WHERE user_id = ?");
            $stmt->bind_param("sssi", $first_name, $last_name, $contact_number, $user_id);
        }
        
        if ($stmt->execute()) {
            $conn->commit();
            
            $_SESSION['first_name'] = $first_name;
            $_SESSION['last_name'] = $last_name;
            if ($profile_picture) {
                $_SESSION['profile_picture'] = $profile_picture;
            }
            echo json_encode(['status' => 'success', 'message' => 'Profile updated successfully!']);
        } else {
            throw new Exception("Failed to update profile: " . $stmt->error);
        }
        $stmt->close();
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Error updating profile: ' . $e->getMessage()]);
    }
    exit();
}

$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone.css">
    <link rel="stylesheet" href="../css/student/account.css">
    <style>
        .profile-pic-upload {
            position: relative;
            display: inline-block;
            cursor: pointer;
        }
        .profile-pic {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #dee2e6;
            transition: all 0.3s;
        }
        .profile-upload-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .profile-pic-upload:hover .profile-upload-overlay {
            opacity: 1;
        }
        .profile-pic-upload:hover .profile-pic {
            border-color: #007bff;
        }
        .profile-dropzone {
            border: 2px dashed #dee2e6;
            border-radius: 8px;
            background: #f8f9fa;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        .profile-dropzone:hover {
            border-color: #0d6efd;
            background: #e9ecef;
        }
        .profile-dropzone .dz-message {
            margin: 1em 0;
            color: #6c757d;
        }
        .dz-success-mark, .dz-error-mark {
            display: none !important;
        }
        .account-section {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        .form-section-title {
            color: #2c3e50;
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 0.75rem;
            margin-bottom: 1.5rem;
        }
        .dz-preview {
            display: none !important;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark bg-primary navbar-expand-lg fixed-top">
        <div class="container-fluid">
            <button class="navbar-toggler me-2" type="button" id="mobileToggle" aria-label="Toggle sidebar">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <button class="btn btn-outline-light d-none d-lg-inline-flex me-3" id="desktopToggle" aria-label="Toggle sidebar">
                <i class="bi bi-list"></i>
            </button>
            
            <a class="navbar-brand fw-bold d-flex align-items-center" href="dashboard.php">
                <img src="../assets/image/logo.png" alt="NCST Logo" class="me-2">
                <span class="d-none d-sm-inline">NCST Lost & Found</span>
            </a>
            
            <!-- User menu -->
            <div class="dropdown ms-auto">
                <button class="btn btn-outline-light dropdown-toggle d-flex align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <?php if (!empty($user['profile_picture'])): ?>
                        <img src="../<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                             alt="Profile" width="32" height="32" class="rounded-circle me-2">
                    <?php else: ?>
                        <img src="https://api.dicebear.com/7.x/identicon/svg?seed=<?php echo $_SESSION['email']; ?>" 
                             alt="Profile" width="32" height="32" class="rounded-circle me-2">
                    <?php endif; ?>
                    <span class="d-none d-md-inline"><?php echo $_SESSION['first_name']; ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="account.php"><i class="bi bi-person-circle me-2"></i>My Account</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="nav flex-column">
            <a href="dashboard.php" class="nav-link">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </a>
            <a href="report_lost.php" class="nav-link">
                <i class="bi bi-plus-circle"></i>
                <span>Report Lost Item</span>
            </a>
            <a href="report_found.php" class="nav-link">
                <i class="bi bi-plus-circle-dotted"></i>
                <span>Report Found Item</span>
            </a>
            <a href="reports.php" class="nav-link">
                <i class="bi bi-search"></i>
                <span>Browse Items</span>
            </a>
            <a href="claim.php" class="nav-link">
                <i class="bi bi-box-seam"></i>
                <span>Claim Item</span>
            </a>
            <a href="account.php" class="nav-link active">
                <i class="bi bi-person-circle"></i>
                <span>My Account</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-10 col-xl-8">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="mb-0"><i class="bi bi-person-circle me-2"></i>My Account</h2>
                        <a href="dashboard.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
                        </a>
                    </div>

                    <!-- Profile Information -->
                    <div class="account-section">
                        <h4 class="form-section-title"><i class="bi bi-person me-2"></i>Profile Information</h4>
                        
                        <div class="text-center mb-4">
                            <div class="profile-pic-upload">
                                <?php if (!empty($user['profile_picture'])): ?>
                                    <img src="../<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                                         alt="Profile Picture" 
                                         class="profile-pic"
                                         id="profilePicture">
                                <?php else: ?>
                                    <img src="https://api.dicebear.com/7.x/identicon/svg?seed=<?php echo $user['email']; ?>" 
                                         alt="Profile Picture" 
                                         class="profile-pic"
                                         id="profilePicture">
                                <?php endif; ?>
                                <div class="profile-upload-overlay" onclick="$('#profileDropzone').click()">
                                    <div class="text-center">
                                        <i class="bi bi-camera fs-4"></i>
                                        <small class="d-block">Change Photo</small>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="profileDropzone" class="profile-dropzone d-none">
                                <div class="dz-message">
                                    <i class="bi bi-cloud-upload display-6 text-muted"></i>
                                    <h6>Drop profile picture here or click to upload</h6>
                                    <span class="text-muted">(JPG, PNG, or GIF, max 2MB)</span>
                                </div>
                            </div>
                            
                            <input type="hidden" name="profile_picture" id="profilePictureInput" 
                                   value="<?php echo htmlspecialchars($user['profile_picture'] ?? ''); ?>">
                        </div>

                        <form id="accountForm">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">First Name</label>
                                    <input type="text" class="form-control" name="first_name" 
                                           value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">Last Name</label>
                                    <input type="text" class="form-control" name="last_name" 
                                           value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Email Address</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" readonly>
                                <div class="form-text">Email address cannot be changed</div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Contact Number</label>
                                <input type="tel" class="form-control" name="contact_number" 
                                       value="<?php echo htmlspecialchars($user['contact_number']); ?>" required
                                       pattern="^09\d{9}$" title="Please enter a valid 11-digit Philippine mobile number starting with 09">
                                <div class="form-text">Format: 09123456789</div>
                            </div>
                            
                            <?php if (!empty($user['student_number'])): ?>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Student Number</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['student_number']); ?>" readonly>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($user['course'])): ?>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Course</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['course']); ?>" readonly>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($user['address'])): ?>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Address</label>
                                <textarea class="form-control" readonly><?php echo htmlspecialchars($user['address']); ?></textarea>
                            </div>
                            <?php endif; ?>
                            
                            <div class="mb-4 p-3 bg-light rounded">
                                <h6 class="fw-semibold mb-2"><i class="bi bi-info-circle me-2"></i>Account Information</h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <small class="text-muted">Member since:</small>
                                        <p class="mb-1 fw-semibold"><?php echo date('F j, Y', strtotime($user['created_at'])); ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <small class="text-muted">Last updated:</small>
                                        <p class="mb-1 fw-semibold"><?php echo date('F j, Y g:i A', strtotime($user['updated_at'])); ?></p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                <a href="dashboard.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-x-circle me-1"></i>Cancel
                                </a>
                                <button type="submit" class="btn btn-primary" id="updateBtn">
                                    <i class="bi bi-check-circle me-1"></i>
                                    <span id="updateText">Update Profile</span>
                                    <div id="updateSpinner" class="spinner-border spinner-border-sm d-none" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>
    <script src="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone-min.js"></script>

    <script>
        $(document).ready(function() {
            const sidebar = $('#sidebar');
            const mainContent = $('#mainContent');
            const desktopToggle = $('#desktopToggle');
            const mobileToggle = $('#mobileToggle');
            
            // Desktop sidebar toggle
            desktopToggle.on('click', function() {
                sidebar.toggleClass('collapsed');
                mainContent.toggleClass('expanded');
                
                const icon = $(this).find('i');
                if (sidebar.hasClass('collapsed')) {
                    icon.removeClass('bi-list').addClass('bi-layout-sidebar');
                } else {
                    icon.removeClass('bi-layout-sidebar').addClass('bi-list');
                }
            });

            // Mobile sidebar toggle
            mobileToggle.on('click', function() {
                sidebar.toggleClass('mobile-open');
                
                if (sidebar.hasClass('mobile-open')) {
                    $('body').append('<div class="sidebar-overlay"></div>');
                    $('.sidebar-overlay').on('click', function() {
                        sidebar.removeClass('mobile-open');
                        $(this).remove();
                    });
                } else {
                    $('.sidebar-overlay').remove();
                }
            });

            // Close sidebar when clicking outside on mobile
            $(document).on('click', function(e) {
                if ($(window).width() <= 768) {
                    if (!$(e.target).closest('#sidebar, #mobileToggle, #desktopToggle').length && 
                        sidebar.hasClass('mobile-open')) {
                        sidebar.removeClass('mobile-open');
                        $('.sidebar-overlay').remove();
                    }
                }
            });

            // Handle window resize
            $(window).on('resize', function() {
                if ($(window).width() > 768) {
                    sidebar.removeClass('mobile-open');
                    $('.sidebar-overlay').remove();
                }
            });

            // Initialize Dropzone for profile pictures
            Dropzone.autoDiscover = false;
            const profileDropzone = new Dropzone("#profileDropzone", {
                url: "../upload/upload_profile.php",
                paramName: "image",
                maxFilesize: 2, // MB
                maxFiles: 1,
                acceptedFiles: "image/jpeg,image/png,image/gif,image/webp",
                addRemoveLinks: false,
                dictDefaultMessage: "",
                dictFileTooBig: "File is too big ({{filesize}}MB). Max filesize: {{maxFilesize}}MB.",
                dictInvalidFileType: "You can't upload files of this type.",
                dictMaxFilesExceeded: "You can only upload up to {{maxFiles}} images.",
                previewsContainer: false,
                init: function() {
                    this.on("success", function(file, response) {
                        try {
                            const result = typeof response === 'string' ? JSON.parse(response) : response;
                            
                            if (result.error) {
                                this.removeFile(file);
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Upload Failed',
                                    text: result.error
                                });
                                return;
                            }
                            
                            // Update profile picture preview
                            $('#profilePicture').attr('src', '../' + result.path);
                            $('#profilePictureInput').val(result.path);
                            
                            // ✅ AUTO-SAVE: Immediately save to database
                            saveProfilePicture(result.path);
                            
                            // Remove the file from dropzone
                            this.removeFile(file);
                            
                        } catch (e) {
                            console.error('Error parsing response:', e);
                            this.removeFile(file);
                            Swal.fire({
                                icon: 'error',
                                title: 'Upload Failed',
                                text: 'Invalid server response'
                            });
                        }
                    });
                    
                    this.on("error", function(file, errorMessage) {
                        console.error("Upload error:", errorMessage);
                        let errorText = 'Upload failed. Please try again.';
                        
                        if (typeof errorMessage === 'object' && errorMessage.error) {
                            errorText = errorMessage.error;
                        } else if (typeof errorMessage === 'string') {
                            try {
                                const errorObj = JSON.parse(errorMessage);
                                errorText = errorObj.error || errorMessage;
                            } catch (e) {
                                errorText = errorMessage;
                            }
                        }
                        
                        Swal.fire({
                            icon: 'error',
                            title: 'Upload Failed',
                            text: errorText
                        });
                        
                        this.removeFile(file);
                    });
                    
                    this.on("addedfile", function(file) {
                        if (this.files.length > 1) {
                            this.removeFile(this.files[0]);
                        }
                    });
                }
            });

            // Function to auto-save profile picture to database
            function saveProfilePicture(imagePath) {
                $.ajax({
                    url: 'account.php',
                    type: 'POST',
                    data: {
                        profile_picture: imagePath,
                        profile_picture_only: 'true'
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.status === 'success') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Success!',
                                text: 'Profile picture has been saved successfully.',
                                timer: 2000,
                                showConfirmButton: false
                            }).then(() => {
                                // Reload to update navbar and everything
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Save Failed',
                                text: response.message
                            });
                        }
                    },
                    error: function() {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Failed to save profile picture to database.'
                        });
                    }
                });
            }

            // Trigger file upload when clicking on profile picture
            $('.profile-pic-upload').on('click', function() {
                $('#profileDropzone').click();
            });

            // Handle form submission
            $('#accountForm').on('submit', function(e) {
                e.preventDefault();
                
                const btn = $('#updateBtn');
                const text = $('#updateText');
                const spinner = $('#updateSpinner');
                
                text.text('Updating...');
                spinner.removeClass('d-none');
                btn.prop('disabled', true);
                
                $.ajax({
                    url: 'account.php',
                    type: 'POST',
                    data: $(this).serialize(),
                    dataType: 'json',
                    success: function(response) {
                        if (response.status === 'success') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Success!',
                                text: response.message,
                                timer: 2000,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Update Failed',
                                text: response.message
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'An error occurred while updating your profile. Please try again.'
                        });
                    },
                    complete: function() {
                        text.text('Update Profile');
                        spinner.addClass('d-none');
                        btn.prop('disabled', false);
                    }
                });
            });

            // Real-time validation for contact number
            $('input[name="contact_number"]').on('input', function() {
                const pattern = /^09\d{9}$/;
                if (!pattern.test(this.value)) {
                    this.setCustomValidity("Please enter a valid 11-digit Philippine mobile number starting with 09");
                } else {
                    this.setCustomValidity("");
                }
            });
        });
    </script>
    
</body>
</html>
<?php $conn->close(); ?>