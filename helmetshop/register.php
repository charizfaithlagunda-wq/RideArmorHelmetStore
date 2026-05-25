<?php
session_start();
require_once 'db.php';

$error = '';
$success = '';
$form_data = [];

// Check if an admin already exists
$admin_check = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'admin'");
$admin_exists = $admin_check->fetch_assoc()['count'] > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? 'customer';
    
    // Store form data for repopulation
    $form_data = ['fullname' => $fullname, 'email' => $email, 'phone' => $phone, 'role' => $role];
    
    // Validation
    if (empty($fullname) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (!in_array($role, ['customer', 'admin'])) {
        $error = "Invalid role selected.";
    } elseif ($role === 'admin' && $admin_exists) {
        $error = "An admin account already exists. Only one admin can be registered.";
    } else {
        // Check if email already exists
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        
        if ($stmt->num_rows > 0) {
            $error = "Email address is already registered. Please login instead.";
        } else {
            $stmt->close();
            
            // Hash password and insert user
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $insert = $conn->prepare("INSERT INTO users (fullname, email, phone, password, role) VALUES (?, ?, ?, ?, ?)");
            $insert->bind_param("sssss", $fullname, $email, $phone, $hashed_password, $role);
            
            if ($insert->execute()) {
                $user_id = $conn->insert_id;
                
                // Auto-login after registration
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_name'] = $fullname;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_role'] = $role;
                $_SESSION['user_phone'] = $phone;
                
                // Redirect based on role
                if ($role === 'admin') {
                    header("Location: admin_dashboard.php");
                } else {
                    header("Location: index.php");
                }
                exit();
            } else {
                $error = "Registration failed: " . $conn->error;
            }
            $insert->close();
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 50px 0;
        }
        .register-card {
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        .register-header {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .register-body {
            padding: 40px;
            background: white;
        }
        .btn-register {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px;
            font-weight: 600;
        }
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
        }
        .input-group-text {
            background: transparent;
            border-right: none;
        }
        .form-control {
            border-left: none;
        }
        .form-control:focus {
            box-shadow: none;
            border-color: #ced4da;
        }
        .password-strength {
            height: 4px;
            margin-top: 5px;
            border-radius: 2px;
            transition: all 0.3s;
        }
        .role-card {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 10px;
        }
        .role-card:hover {
            border-color: #667eea;
            background: #f8f9ff;
        }
        .role-card.active {
            border-color: #667eea;
            background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
        }
        .role-card input {
            display: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-7 col-lg-6">
                <div class="card register-card">
                    <div class="register-header">
                        <i class="bi bi-person-plus display-1"></i>
                        <h2 class="mt-3">Create Account</h2>
                        <p class="mb-0">Join HelmetShop for premium helmets</p>
                    </div>
                    <div class="register-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                                <?= htmlspecialchars($error) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($admin_exists): ?>
                            <div class="alert alert-info">
                                <i class="bi bi-info-circle-fill me-2"></i>
                                <strong>Note:</strong> An admin account already exists. New registrations will be customers only.
                                <br><small>Admin email: 
                                    <?php 
                                    $admin_email = $conn->query("SELECT email FROM users WHERE role = 'admin'")->fetch_assoc();
                                    echo htmlspecialchars($admin_email['email']);
                                    ?>
                                </small>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning">
                                <i class="bi bi-shield-lock-fill me-2"></i>
                                <strong>First Registration!</strong> You can register as an admin. Only one admin account is allowed.
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" id="registerForm">
                            <div class="row">
                                <div class="col-12 mb-3">
                                    <label class="form-label fw-bold">Full Name *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-person"></i>
                                        </span>
                                        <input type="text" name="fullname" class="form-control" 
                                               placeholder="Enter your full name" 
                                               value="<?= htmlspecialchars($form_data['fullname'] ?? '') ?>" required>
                                    </div>
                                </div>
                                
                                <div class="col-12 mb-3">
                                    <label class="form-label fw-bold">Email Address *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-envelope"></i>
                                        </span>
                                        <input type="email" name="email" class="form-control" 
                                               placeholder="Enter your email" 
                                               value="<?= htmlspecialchars($form_data['email'] ?? '') ?>" required>
                                    </div>
                                </div>
                                
                                <div class="col-12 mb-3">
                                    <label class="form-label fw-bold">Phone Number</label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-phone"></i>
                                        </span>
                                        <input type="tel" name="phone" class="form-control" 
                                               placeholder="Enter your phone number"
                                               value="<?= htmlspecialchars($form_data['phone'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Password *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-lock"></i>
                                        </span>
                                        <input type="password" name="password" id="password" class="form-control" 
                                               placeholder="Create password" required>
                                    </div>
                                    <div class="password-strength" id="passwordStrength"></div>
                                    <small class="text-muted">Minimum 6 characters</small>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Confirm Password *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-check-circle"></i>
                                        </span>
                                        <input type="password" name="confirm_password" id="confirmPassword" class="form-control" 
                                               placeholder="Confirm password" required>
                                    </div>
                                    <div id="passwordMatch" class="small mt-1"></div>
                                </div>
                                
                                <div class="col-12 mb-4">
                                    <label class="form-label fw-bold">Account Type</label>
                                    
                                    <!-- Customer Role -->
                                    <div class="role-card <?= (!isset($form_data['role']) || $form_data['role'] == 'customer') ? 'active' : '' ?>" 
                                         onclick="selectRole('customer')">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <i class="bi bi-person-badge fs-2 text-primary"></i>
                                            </div>
                                            <div class="flex-grow-1 ms-3">
                                                <h6 class="mb-0">Customer Account</h6>
                                                <small class="text-muted">Shop for helmets, track orders, leave reviews</small>
                                            </div>
                                            <div class="flex-shrink-0">
                                                <i class="bi bi-check-circle-fill text-success" style="font-size: 24px;"></i>
                                            </div>
                                        </div>
                                        <input type="radio" name="role" value="customer" <?= (!isset($form_data['role']) || $form_data['role'] == 'customer') ? 'checked' : '' ?>>
                                    </div>
                                    
                                    <!-- Admin Role (Only if no admin exists) -->
                                    <?php if (!$admin_exists): ?>
                                    <div class="role-card <?= (isset($form_data['role']) && $form_data['role'] == 'admin') ? 'active' : '' ?>" 
                                         onclick="selectRole('admin')">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0">
                                                <i class="bi bi-shield-lock-fill fs-2 text-danger"></i>
                                            </div>
                                            <div class="flex-grow-1 ms-3">
                                                <h6 class="mb-0">Admin Account</h6>
                                                <small class="text-muted">Manage products, orders, users, and site settings</small>
                                            </div>
                                            <div class="flex-shrink-0">
                                                <i class="bi bi-check-circle-fill text-success" style="font-size: 24px;"></i>
                                            </div>
                                        </div>
                                        <input type="radio" name="role" value="admin" <?= (isset($form_data['role']) && $form_data['role'] == 'admin') ? 'checked' : '' ?>>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="terms" required>
                                <label class="form-check-label" for="terms">
                                    I agree to the <a href="#" class="text-decoration-none">Terms of Service</a> and 
                                    <a href="#" class="text-decoration-none">Privacy Policy</a>
                                </label>
                            </div>
                            
                            <button type="submit" class="btn btn-primary btn-register w-100">
                                <i class="bi bi-person-plus me-2"></i>Create Account
                            </button>
                        </form>
                        
                        <hr class="my-4">
                        
                        <div class="text-center">
                            <p class="mb-0">Already have an account? 
                                <a href="login.php" class="text-decoration-none fw-bold">Sign In</a>
                            </p>
                        </div>
                        
                        <div class="mt-4 text-center">
                            <small class="text-muted">
                                <i class="bi bi-shield-check"></i> Your information is safe with us
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Password strength checker
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('confirmPassword');
        const strengthDiv = document.getElementById('passwordStrength');
        const matchDiv = document.getElementById('passwordMatch');
        
        passwordInput.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            let strengthColor = '';
            
            if (password.length >= 6) strength++;
            if (password.match(/[a-z]+/)) strength++;
            if (password.match(/[A-Z]+/)) strength++;
            if (password.match(/[0-9]+/)) strength++;
            if (password.match(/[$@#&!]+/)) strength++;
            
            switch(strength) {
                case 0:
                case 1:
                    strengthColor = '#dc3545';
                    break;
                case 2:
                case 3:
                    strengthColor = '#ffc107';
                    break;
                case 4:
                case 5:
                    strengthColor = '#28a745';
                    break;
            }
            
            if (password.length > 0) {
                strengthDiv.style.height = '4px';
                strengthDiv.style.backgroundColor = strengthColor;
                strengthDiv.style.width = (strength * 20) + '%';
            } else {
                strengthDiv.style.height = '0';
            }
            
            checkPasswordMatch();
        });
        
        function checkPasswordMatch() {
            const password = passwordInput.value;
            const confirm = confirmInput.value;
            
            if (confirm.length > 0) {
                if (password === confirm) {
                    matchDiv.innerHTML = '<i class="bi bi-check-circle-fill text-success"></i> Passwords match';
                    matchDiv.style.color = '#28a745';
                } else {
                    matchDiv.innerHTML = '<i class="bi bi-exclamation-circle-fill text-danger"></i> Passwords do not match';
                    matchDiv.style.color = '#dc3545';
                }
            } else {
                matchDiv.innerHTML = '';
            }
        }
        
        confirmInput.addEventListener('input', checkPasswordMatch);
        
        // Role selection
        function selectRole(role) {
            document.querySelectorAll('.role-card').forEach(card => {
                card.classList.remove('active');
            });
            event.currentTarget.classList.add('active');
            document.querySelector(`input[name="role"][value="${role}"]`).checked = true;
        }
        
        // Form validation
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = passwordInput.value;
            const confirm = confirmInput.value;
            
            if (password !== confirm) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
                return false;
            }
            
            if (!document.getElementById('terms').checked) {
                e.preventDefault();
                alert('Please agree to the Terms of Service and Privacy Policy');
                return false;
            }
        });
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>