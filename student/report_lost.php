<?php
require_once '../config/session_check.php';
if (!isStudent()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';

$user_id = $_SESSION['user_id'];


if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = $conn->real_escape_string(trim($_POST['title']));
    $description = $conn->real_escape_string(trim($_POST['description']));
    $category_id = intval($_POST['category_id']);
    $category_other = $conn->real_escape_string(trim($_POST['category_other']));
    $location = $conn->real_escape_string(trim($_POST['location']));
    $location_other = $conn->real_escape_string(trim($_POST['location_other']));
    $date_lost = $conn->real_escape_string($_POST['date_lost']);
    $color = $conn->real_escape_string(trim($_POST['color']));
    $color_other = $conn->real_escape_string(trim($_POST['color_other']));
    $brand = $conn->real_escape_string(trim($_POST['brand']));
    $brand_other = $conn->real_escape_string(trim($_POST['brand_other']));
    $contact_info = $conn->real_escape_string(trim($_POST['contact_info']));
    
    
    if (!empty($category_other) && $category_id == -1) {
        
        $stmt = $conn->prepare("INSERT INTO categories (category_name) VALUES (?)");
        $stmt->bind_param("s", $category_other);
        if ($stmt->execute()) {
            $category_id = $conn->insert_id;
        }
        $stmt->close();
    }
    
    if (!empty($location_other)) {
        $location = $location_other;
    }
    
    if (!empty($color_other)) {
        $color = $color_other;
    }
    
    if (!empty($brand_other)) {
        $brand = $brand_other;
    }
    

    if (empty($title) || empty($description) || empty($location) || empty($date_lost) || $category_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill in all required fields.']);
        exit();
    }
    
    
    if (strtotime($date_lost) > time()) {
        echo json_encode(['status' => 'error', 'message' => 'Date lost cannot be in the future.']);
        exit();
    }
    
    
    $conn->begin_transaction();
    
    try {
        
        $stmt = $conn->prepare("INSERT INTO items (user_id, category_id, title, description, item_type, location, date_lost_found, color, brand, contact_info, status, image_path) VALUES (?, ?, ?, ?, 'lost', ?, ?, ?, ?, ?, 'approved', NULL)");
        $stmt->bind_param("iisssssss", $user_id, $category_id, $title, $description, $location, $date_lost, $color, $brand, $contact_info);

        if ($stmt->execute()) {
            $item_id = $conn->insert_id;
            $stmt->close();
            
            
            if (isset($_POST['uploaded_images']) && !empty($_POST['uploaded_images'])) {
                $image_paths = json_decode($_POST['uploaded_images'], true);
                
                if (is_array($image_paths) && count($image_paths) > 0) {
                    $stmt_img = $conn->prepare("INSERT INTO item_images (item_id, image_path) VALUES (?, ?)");
                    
                    foreach ($image_paths as $image_path) {
                    
                        if (!empty($image_path) && file_exists('../' . $image_path)) {
                            $stmt_img->bind_param("is", $item_id, $image_path);
                            if (!$stmt_img->execute()) {
                                throw new Exception("Failed to insert image: " . $stmt_img->error);
                            }
                        }
                    }
                    $stmt_img->close();
                }
            }
            
        
            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Lost item reported successfully! It is now visible in the reports page.']);
            
        } else {
            throw new Exception("Failed to insert item: " . $stmt->error);
        }
        
    } catch (Exception $e) {
        
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Error reporting lost item: ' . $e->getMessage()]);
    }
    exit();
}


$categories = $conn->query("SELECT * FROM categories ORDER BY category_name");


$locations = $conn->query("SELECT DISTINCT location FROM items WHERE location IS NOT NULL AND location != '' ORDER BY location LIMIT 20");
$colors = $conn->query("SELECT DISTINCT color FROM items WHERE color IS NOT NULL AND color != '' ORDER BY color LIMIT 20");
$brands = $conn->query("SELECT DISTINCT brand FROM items WHERE brand IS NOT NULL AND brand != '' ORDER BY brand LIMIT 20");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Lost Item | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    
    
    <link rel="stylesheet" href="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.css">
    
    <link rel="stylesheet" href="../css/student/report_lost.css">
    <style>
        .dropzone {
            border: 2px dashed #dee2e6;
            border-radius: 8px;
            background: #f8f9fa;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        .dropzone:hover {
            border-color: #dc3545;
            background: #e9ecef;
        }
        .dropzone .dz-message {
            margin: 2em 0;
            color: #6c757d;
        }
        .image-preview {
            margin-top: 20px;
        }
        .carousel-item img {
            max-height: 300px;
            object-fit: contain;
        }
        .carousel-control-prev, .carousel-control-next {
            background-color: rgba(0,0,0,0.3);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            top: 50%;
            transform: translateY(-50%);
        }
        .other-input {
            display: none;
            margin-top: 10px;
        }
        .note-editor {
            border-radius: 8px;
            overflow: hidden;
        }
        .note-editor .note-toolbar {
            background-color: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        .note-editor .note-editable {
            min-height: 200px;
        }
        .dz-preview {
            margin: 10px;
        }
        .dz-image img {
            border-radius: 8px;
        }
        .dz-details, .dz-progress, .dz-error-message {
            display: none;
        }
        .uploaded-images-container {
            margin-top: 20px;
        }
        .image-thumbnail {
            position: relative;
            display: inline-block;
            margin: 5px;
        }
        .image-thumbnail img {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #dee2e6;
        }
        .remove-image {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #dc3545;
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
            border: 2px solid white;
        }
        .dz-success-mark, .dz-error-mark {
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
                    <?php
                    // Get current user's profile picture directly from database
                    $profile_stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
                    $profile_stmt->bind_param("i", $user_id);
                    $profile_stmt->execute();
                    $profile_result = $profile_stmt->get_result();
                    $user_profile = $profile_result->fetch_assoc();
                    $profile_stmt->close();
                    
                    if (!empty($user_profile['profile_picture'])): ?>
                        <img src="../<?php echo htmlspecialchars($user_profile['profile_picture']); ?>" 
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
            <a href="report_lost.php" class="nav-link active">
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
            <a href="account.php" class="nav-link">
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
                        <h2 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Report Lost Item</h2>
                        <a href="dashboard.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
                        </a>
                    </div>

                    <div class="card report-card">
                        <div class="card-header bg-danger text-white">
                            <h5 class="card-title mb-0"><i class="bi bi-info-circle me-2"></i>Lost Item Information</h5>
                        </div>
                        <div class="card-body p-4">
                            <form id="reportForm" enctype="multipart/form-data">
                                <!-- Image Upload Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-images me-2"></i>Item Images</h6>
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle me-2"></i>Upload clear images of the lost item (if available). You can upload multiple images.
                                    </div>
                                    
                                    <div id="imageDropzone" class="dropzone">
                                        <div class="dz-message">
                                            <i class="bi bi-cloud-upload display-4 text-muted"></i>
                                            <h5>Drop images here or click to upload</h5>
                                            <span class="text-muted">(Maximum 5 images, 2MB each)</span>
                                        </div>
                                    </div>
                                    
                                    <div id="uploadedImages" class="uploaded-images-container"></div>
                                    
                                    <input type="hidden" name="uploaded_images" id="uploadedImagesInput">
                                </div>

                                <!-- Basic Information Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-card-text me-2"></i>Basic Information</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Item Title *</label>
                                            <input type="text" class="form-control" name="title" 
                                                   placeholder="e.g., Black Wallet, Samsung Phone, etc." required
                                                   maxlength="100">
                                            <div class="form-text">Brief description of the lost item</div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Category *</label>
                                            <select class="form-control" name="category_id" id="category_id" required>
                                                <option value="">Select a category</option>
                                                <?php 
                                                $categories->data_seek(0); // Reset pointer
                                                while($category = $categories->fetch_assoc()): ?>
                                                    <option value="<?php echo $category['category_id']; ?>">
                                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                                    </option>
                                                <?php endwhile; ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="category_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="category_other" 
                                                       placeholder="Enter new category name" maxlength="50">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Description *</label>
                                        <textarea class="form-control" id="description" name="description" rows="4" 
                                                  placeholder="Provide detailed description of the item, including any distinctive features, contents, condition, etc."
                                                  required></textarea>
                                        <div class="form-text">Be as detailed as possible to help identify your item</div>
                                    </div>
                                </div>

                                <!-- Location & Date Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-geo-alt me-2"></i>Location & Date</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Where did you lose it? *</label>
                                            <select class="form-control" name="location" id="location">
                                                <option value="">Select a location</option>
                                                <?php 
                                                if ($locations && $locations->num_rows > 0) {
                                                    $locations->data_seek(0);
                                                    while($loc = $locations->fetch_assoc()): ?>
                                                        <option value="<?php echo htmlspecialchars($loc['location']); ?>">
                                                            <?php echo htmlspecialchars($loc['location']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="location_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="location_other" 
                                                       placeholder="Enter location where you lost the item" maxlength="100">
                                            </div>
                                            <div class="form-text">Specific location where you last had the item</div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">When did you lose it? *</label>
                                            <input type="date" class="form-control" name="date_lost" 
                                                   max="<?php echo date('Y-m-d'); ?>" required>
                                            <div class="form-text">Approximate date when you lost the item</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Item Details Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-tags me-2"></i>Item Details</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Color *</label>
                                            <select class="form-control" name="color" id="color">
                                                <option value="">Select a color</option>
                                                <?php 
                                                if ($colors && $colors->num_rows > 0) {
                                                    $colors->data_seek(0);
                                                    while($col = $colors->fetch_assoc()): ?>
                                                        <option value="<?php echo htmlspecialchars($col['color']); ?>">
                                                            <?php echo htmlspecialchars($col['color']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="color_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="color_other" 
                                                       placeholder="Enter color of the item" maxlength="30">
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Brand *</label>
                                            <select class="form-control" name="brand" id="brand">
                                                <option value="">Select a brand</option>
                                                <?php 
                                                if ($brands && $brands->num_rows > 0) {
                                                    $brands->data_seek(0);
                                                    while($br = $brands->fetch_assoc()): ?>
                                                        <option value="<?php echo htmlspecialchars($br['brand']); ?>">
                                                            <?php echo htmlspecialchars($br['brand']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="brand_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="brand_other" 
                                                       placeholder="Enter brand of the item" maxlength="50">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Contact Information -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-telephone me-2"></i>Contact Information *</h6>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Additional Contact Info *</label>
                                        <input type="text" class="form-control" name="contact_info" 
                                            placeholder="e.g., Alternative phone number, specific instructions for contact"
                                            value="<?php echo $_SESSION['contact_number'] ?? ''; ?>" required>
                                        <div class="form-text">Please provide the best phone number or method for people to contact you if they find your item. This field is required.</div>
                                    </div>
                                </div>

                                <!-- Important Notes -->
                                <div class="alert alert-info">
                                    <h6><i class="bi bi-exclamation-circle me-2"></i>Important Notes</h6>
                                    <ul class="mb-0">
                                        <li><strong>Admin Report:</strong> This item will be automatically approved and published immediately</li>
                                        <li>Provide accurate information to increase chances of recovery</li>
                                        <li>You will be contacted if someone finds your item or you can submit a claim.</li>
                                        <li>Keep your contact information updated in your account settings</li>
                                        <li>Include clear images if available to help identify your item</li>
                                    </ul>
                                </div>

                                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                    <a href="dashboard.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-x-circle me-1"></i>Cancel
                                    </a>
                                    <button type="submit" class="btn btn-danger" id="submitBtn">
                                        <i class="bi bi-send me-1"></i>
                                        <span id="submitText">Submit Report</span>
                                        <div id="submitSpinner" class="spinner-border spinner-border-sm d-none" role="status">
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
    </div>

    <!-- Image Preview Modal -->
    <div class="modal fade" id="imagePreviewModal" tabindex="-1" aria-labelledby="imagePreviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="imagePreviewModalLabel">Item Images</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="imageCarousel" class="carousel slide" data-bs-ride="carousel">
                        <div class="carousel-inner" id="carouselInner">
                            <!-- Images will be inserted here by JavaScript -->
                        </div>
                        <button class="carousel-control-prev" type="button" data-bs-target="#imageCarousel" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Previous</span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#imageCarousel" data-bs-slide="next">
                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Next</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>
    
    
    <script src="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone-min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.js"></script>

    <script>
        $(document).ready(function() {
            const sidebar = $('#sidebar');
            const mainContent = $('#mainContent');
            const desktopToggle = $('#desktopToggle');
            const mobileToggle = $('#mobileToggle');
            let isCollapsed = false;
            
            
            $('#description').summernote({
                height: 200,
                toolbar: [
                    ['style', ['bold', 'italic', 'underline', 'clear']],
                    ['font', ['strikethrough']],
                    ['para', ['ul', 'ol', 'paragraph']],
                    ['insert', ['link']],
                    ['view', ['fullscreen', 'codeview']]
                ],
                placeholder: 'Provide detailed description of the item, including any distinctive features, contents, condition, etc.'
            });

            
            Dropzone.autoDiscover = false;
            const myDropzone = new Dropzone("#imageDropzone", {
                url: "../upload/upload_image.php",
                paramName: "image",
                maxFilesize: 2, // MB
                maxFiles: 5,
                acceptedFiles: "image/jpeg,image/png,image/gif,image/webp",
                addRemoveLinks: true,
                dictDefaultMessage: "",
                dictRemoveFile: "Remove",
                dictFileTooBig: "File is too big ({{filesize}}MB). Max filesize: {{maxFilesize}}MB.",
                dictInvalidFileType: "You can't upload files of this type.",
                dictMaxFilesExceeded: "You can only upload up to {{maxFiles}} images.",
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
                            
                            
                            file.serverPath = result.path;
                            
                            
                            addImageThumbnail(result.path, file.name);
                            
                            
                            updateUploadedImagesInput();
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
                        Swal.fire({
                            icon: 'error',
                            title: 'Upload Failed',
                            text: typeof errorMessage === 'string' ? errorMessage : 'Upload failed'
                        });
                    });
                    
                    this.on("removedfile", function(file) {
                        
                        if (file.serverPath) {
                            $.post("../upload/remove_image.php", {path: file.serverPath});
                        }
                        
                        
                        $(`.image-thumbnail[data-filename="${file.name}"]`).remove();
                        
                        
                        updateUploadedImagesInput();
                    });
                }
            });
            
    
            function addImageThumbnail(imagePath, fileName) {
                const thumbnail = `
                    <div class="image-thumbnail" data-filename="${fileName}">
                        <img src="../${imagePath}" alt="Uploaded image" class="img-thumbnail">
                        <div class="remove-image" onclick="removeImage('${fileName}')">
                            <i class="bi bi-x"></i>
                        </div>
                    </div>
                `;
                $('#uploadedImages').append(thumbnail);
            }
            
            
            window.removeImage = function(fileName) {
                
                myDropzone.files.forEach(file => {
                    if (file.name === fileName) {
                        myDropzone.removeFile(file);
                    }
                });
            }
            
            
            function updateUploadedImagesInput() {
                const imagePaths = [];
                myDropzone.files.forEach(file => {
                    if (file.serverPath) {
                        imagePaths.push(file.serverPath);
                    }
                });
                $('#uploadedImagesInput').val(JSON.stringify(imagePaths));
            }
            
        
            $(document).on('click', '.image-thumbnail img', function() {
                const images = [];
                $('.image-thumbnail img').each(function() {
                    images.push($(this).attr('src'));
                });
                
                const carouselInner = $('#carouselInner');
                carouselInner.empty();
                
                images.forEach((src, index) => {
                    const activeClass = index === 0 ? 'active' : '';
                    carouselInner.append(`
                        <div class="carousel-item ${activeClass}">
                            <img src="${src}" class="d-block w-100" alt="Item image ${index + 1}">
                        </div>
                    `);
                });
                
                $('#imagePreviewModal').modal('show');
            });
            
            
            $('#category_id, #location, #color, #brand').on('change', function() {
                const field = $(this).attr('id');
                const value = $(this).val();
                
                if (value === '-1') {
                    $(`#${field}_other_container`).show();
                    $(`#${field}_other_container input`).prop('required', true);
                } else {
                    $(`#${field}_other_container`).hide();
                    $(`#${field}_other_container input`).prop('required', false);
                }
            });
            
            
            desktopToggle.on('click', function() {
                isCollapsed = !isCollapsed;
                sidebar.toggleClass('collapsed', isCollapsed);
                mainContent.toggleClass('expanded', isCollapsed);
                
            
                const icon = $(this).find('i');
                icon.toggleClass('bi-list', !isCollapsed);
                icon.toggleClass('bi-layout-sidebar', isCollapsed);
            });

            
            mobileToggle.on('click', function() {
                sidebar.toggleClass('mobile-open');
            });
            
        
            $(document).on('click', function(e) {
                if ($(window).width() <= 768) {
                    if (!sidebar.is(e.target) && sidebar.has(e.target).length === 0 && 
                        !mobileToggle.is(e.target) && mobileToggle.has(e.target).length === 0) {
                        sidebar.removeClass('mobile-open');
                    }
                }
            });

        
            $(window).on('resize', function() {
                if ($(window).width() > 768) {
                    sidebar.removeClass('mobile-open');
                }
            });

    
            
            $('#reportForm').on('submit', function(e) {
                e.preventDefault();
                
                if (!validateForm()) {
                    return;
                }
                
                showItemPreview();
            });

            function showItemPreview() {
                const formData = new FormData(document.getElementById('reportForm'));
                
            
                const title = formData.get('title');
                const categorySelect = document.querySelector('select[name="category_id"]');
                const categoryText = categorySelect.value === '-1' ? formData.get('category_other') : categorySelect.options[categorySelect.selectedIndex].text;
                const description = $('#description').summernote('code');
                const locationSelect = document.querySelector('select[name="location"]');
                const locationText = locationSelect.value === '-1' ? formData.get('location_other') : locationSelect.options[locationSelect.selectedIndex].text;
                const dateLost = formData.get('date_lost');
                const colorSelect = document.querySelector('select[name="color"]');
                const colorText = colorSelect.value === '-1' ? formData.get('color_other') : (colorSelect.value ? colorSelect.options[colorSelect.selectedIndex].text : 'Not specified');
                const brandSelect = document.querySelector('select[name="brand"]');
                const brandText = brandSelect.value === '-1' ? formData.get('brand_other') : (brandSelect.value ? brandSelect.options[brandSelect.selectedIndex].text : 'Not specified');
                const contactInfo = formData.get('contact_info') || 'Not specified';

            
                const uploadedImages = document.getElementById('uploadedImagesInput').value;
                let imagesHtml = '<p class="text-muted">No images uploaded</p>';
                
                if (uploadedImages) {
                    try {
                        const imagePaths = JSON.parse(uploadedImages);
                        if (Array.isArray(imagePaths) && imagePaths.length > 0) {
                            imagesHtml = imagePaths.map(path => `
                                <div class="image-thumbnail-preview">
                                    <img src="../${path}" alt="Preview" style="width: 80px; height: 80px; object-fit: cover; border-radius: 8px; border: 2px solid #dee2e6;">
                                </div>
                            `).join('');
                            imagesHtml = `<div class="d-flex flex-wrap gap-2 mt-2">${imagesHtml}</div>`;
                        }
                    } catch (e) {
                        console.error('Error parsing images:', e);
                    }
                }

                Swal.fire({
                    title: 'Review Your Lost Item',
                    html: `
                        <div class="text-start" style="max-height: 60vh; overflow-y: auto;">
                            <div class="alert alert-warning mb-3">
                                <i class="bi bi-eye me-2"></i>
                                <strong>Preview:</strong> Please review all information before submitting.
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <h6 class="border-bottom pb-2">Item Details</h6>
                                    <p><strong>Title:</strong> ${title}</p>
                                    <p><strong>Category:</strong> ${categoryText}</p>
                                    <p><strong>Color:</strong> ${colorText}</p>
                                    <p><strong>Brand:</strong> ${brandText}</p>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="border-bottom pb-2">Lost Details</h6>
                                    <p><strong>Location:</strong> ${locationText}</p>
                                    <p><strong>Date Lost:</strong> ${new Date(dateLost).toLocaleDateString()}</p>
                                    <p><strong>Contact Info:</strong> ${contactInfo}</p>
                                </div>
                            </div>
                            
                            <div class="mt-3">
                                <h6 class="border-bottom pb-2">Description</h6>
                                <div class="bg-light p-3 rounded" style="max-height: 100px; overflow-y: auto;">
                                    ${description ? description.replace(/<[^>]*>/g, '') : '<span class="text-muted">No description provided</span>'}
                                </div>
                            </div>
                            
                            <div class="mt-3">
                                <h6 class="border-bottom pb-2">Images (${uploadedImages ? JSON.parse(uploadedImages).length : 0})</h6>
                                ${imagesHtml}
                            </div>
                            
                            <div class="alert alert-info mt-3">
                                <i class="bi bi-info-circle me-2"></i>
                                Once submitted, this report will be publicly visible to help others identify your lost item.
                            </div>
                        </div>
                    `,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: '<i class="bi bi-check-lg me-1"></i> Yes, Submit Lost Report',
                    cancelButtonText: '<i class="bi bi-pencil me-1"></i> Edit Information',
                    reverseButtons: true,
                    width: '800px',
                    showClass: {
                        popup: 'animate__animated animate__fadeInDown'
                    },
                    hideClass: {
                        popup: 'animate__animated animate__fadeOutUp'
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        submitForm();
                    }
                });
            }

            function validateForm() {
                const requiredFields = [
                    { element: 'input[name="title"]', name: 'Item Title' },
                    { element: 'select[name="category_id"]', name: 'Category' },
                    { element: 'textarea[name="description"]', name: 'Description' },
                    { element: 'select[name="location"]', name: 'Location' },
                    { element: 'input[name="date_lost"]', name: 'Date Lost' },
                    { element: 'input[name="contact_info"]', name: 'Contact Information' }
                ];
                
                for (let field of requiredFields) {
                    const element = document.querySelector(field.element);
                    if (!element.value.trim()) {
                        Swal.fire({
                            title: 'Missing Information',
                            text: `${field.name} is required. Please fill in this field.`,
                            icon: 'warning',
                            confirmButtonColor: '#0d6efd'
                        });
                        element.focus();
                        return false;
                    }
                }
                
                
                const categoryId = document.querySelector('select[name="category_id"]').value;
                if (categoryId === '-1') {
                    const categoryOther = document.querySelector('input[name="category_other"]').value.trim();
                    if (!categoryOther) {
                        Swal.fire({
                            title: 'Missing Information',
                            text: 'Please specify the category name since you selected "Other".',
                            icon: 'warning',
                            confirmButtonColor: '#0d6efd'
                        });
                        document.querySelector('input[name="category_other"]').focus();
                        return false;
                    }
                }
                
                
                const description = $('#description').summernote('code');
                if (!description || description.replace(/<[^>]*>/g, '').trim().length === 0) {
                    Swal.fire({
                        title: 'Missing Information',
                        text: 'Description is required. Please provide a description of your lost item.',
                        icon: 'warning',
                        confirmButtonColor: '#0d6efd'
                    });
                    $('#description').summernote('focus');
                    return false;
                }
                
                return true;
            }

            function submitForm() {
                
                const btn = $('#submitBtn');
                const text = $('#submitText');
                const spinner = $('#submitSpinner');
                
                text.text('Submitting...');
                spinner.removeClass('d-none');
                btn.prop('disabled', true);
                
                
                const description = $('#description').summernote('code');
                $('#description').val(description);
                
                
                const formData = new FormData(document.getElementById('reportForm'));
                
                $.ajax({
                    url: 'report_lost.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(response) {
                        if (response.status === 'success') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Lost Report Submitted!',
                                text: response.message,
                                confirmButtonColor: '#dc3545',
                                confirmButtonText: 'OK'
                            }).then(() => {
                                window.location.href = 'reports.php';
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Submission Failed',
                                text: response.message,
                                confirmButtonColor: '#dc3545'
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'An error occurred while submitting your report. Please try again.',
                            confirmButtonColor: '#dc3545'
                        });
                    },
                    complete: function() {
                        text.text('Submit Report');
                        spinner.addClass('d-none');
                        btn.prop('disabled', false);
                    }
                });
            }


            
            $('input[name="date_lost"]').attr('max', new Date().toISOString().split('T')[0]);
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>