<?php
session_start();

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MindCare Connect - Professional Mental Health Services</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
</head>
<body>
    <div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately. This platform is not for emergencies.</span>
    </div>

    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </div>

            <ul class="nav-links">
                <li><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                <li><a href="#about"><i class="fas fa-info-circle"></i> About</a></li>
                <li><a href="#features"><i class="fas fa-star"></i> Features</a></li>
                <li><a href="#how-it-works"><i class="fas fa-play-circle"></i> How It Works</a></li>
                <?php if(isset($_SESSION['user_id'])): ?>
                    <li><a href="dashboard.php" class="btn btn-accent" style="padding: 0.5rem 1.5rem;">
                        <i class="fas fa-user-circle"></i> Dashboard
                    </a></li>
                    <li><a href="logout.php" class="btn btn-secondary" style="padding: 0.5rem 1.5rem;">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a></li>
                <?php else: ?>
                    <li><a href="login.php" class="btn btn-primary" style="padding: 0.5rem 1.5rem;">
                        <i class="fas fa-sign-in-alt"></i> Login
                    </a></li>
                    <li><a href="signup.php" class="btn btn-secondary" style="padding: 0.5rem 1.5rem;">
                        <i class="fas fa-user-plus"></i> Sign Up
                    </a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <section class="hero">
        <div class="hero-content">
            <h1>Professional Mental Health Support, Anytime, Anywhere</h1>
            <p>Connect with licensed therapists through our secure, confidential platform. Your mental wellness journey starts here.</p>
            <div class="cta-buttons">
                <a href="signup.php?role=patient" class="btn btn-primary btn-large">
                    <i class="fas fa-user-md"></i> Get Help as Patient
                </a>
                <a href="signup.php?role=therapist" class="btn btn-secondary btn-large">
                    <i class="fas fa-graduation-cap"></i> Join as Therapist
                </a>
                <a href="login.php" class="btn btn-accent btn-large">
                    <i class="fas fa-sign-in-alt"></i> Login to Dashboard
                </a>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features" id="features">
        <div class="section-title">
            <h2>Why Choose MindCare Connect?</h2>
            <p>Secure, professional, and accessible mental health services</p>
        </div>
        
        <div class="features-grid">
            <!-- Feature 1 -->
            <div class="feature-card">
                <i class="fas fa-shield-alt"></i>
                <h3>Secure & Confidential</h3>
                <p>End-to-end encrypted sessions and HIPAA compliant data protection ensure your privacy and security.</p>
            </div>
            
            <!-- Feature 2 -->
            <div class="feature-card">
                <i class="fas fa-user-check"></i>
                <h3>Verified Professionals</h3>
                <p>All therapists are licensed, background-checked, and verified by our admin team for quality assurance.</p>
            </div>
            
            <!-- Feature 3 -->
            <div class="feature-card">
                <i class="fas fa-calendar-check"></i>
                <h3>Flexible Scheduling</h3>
                <p>Book appointments at your convenience with real-time availability from therapists across time zones.</p>
            </div>
            
            <!-- Feature 4 -->
            <div class="feature-card">
                <i class="fas fa-mobile-alt"></i>
                <h3>Accessible Platform</h3>
                <p>Access therapy sessions from any device - desktop, tablet, or mobile - wherever you're comfortable.</p>
            </div>
            
            <!-- Feature 5 -->
            <div class="feature-card">
                <i class="fas fa-hand-holding-heart"></i>
                <h3>Personalized Matching</h3>
                <p>Our intelligent system matches you with therapists based on your needs, preferences, and goals.</p>
            </div>
            
            <!-- Feature 6 -->
            <div class="feature-card">
                <i class="fas fa-file-contract"></i>
                <h3>Secure Billing</h3>
                <p>Transparent pricing and secure payment processing with detailed receipts for all sessions.</p>
            </div>
        </div>
    </section>

    <!-- How It Works Section -->
    <section class="features" id="how-it-works" style="background-color: #f8f9fa; border-radius: 15px;">
        <div class="section-title">
            <h2>How It Works</h2>
            <p>Three simple steps to start your mental wellness journey</p>
        </div>
        
        <div class="features-grid">
            <!-- Step 1 -->
            <div class="feature-card">
                <div style="background-color: var(--primary-color); color: white; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; font-weight: bold; margin: 0 auto 1rem;">
                    1
                </div>
                <h3>Create Your Profile</h3>
                <p>Sign up securely and complete your profile. Patients can specify their needs, therapists can showcase their expertise.</p>
            </div>
            
            <!-- Step 2 -->
            <div class="feature-card">
                <div style="background-color: var(--secondary-color); color: white; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; font-weight: bold; margin: 0 auto 1rem;">
                    2
                </div>
                <h3>Find Your Match</h3>
                <p>Browse verified therapists or let our system match you based on your specific needs and preferences.</p>
            </div>
            
            <!-- Step 3 -->
            <div class="feature-card">
                <div style="background-color: var(--accent-color); color: white; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; font-weight: bold; margin: 0 auto 1rem;">
                    3
                </div>
                <h3>Start Your Sessions</h3>
                <p>Book appointments, join secure video sessions, and begin your journey toward better mental health.</p>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section class="features" id="about">
        <div class="section-title">
            <h2>About MindCare Connect</h2>
            <p>Bridging the gap between mental health professionals and those seeking support</p>
        </div>
        
        <div style="max-width: 800px; margin: 0 auto; text-align: center;">
            <p style="font-size: 1.1rem; line-height: 1.8; margin-bottom: 2rem;">
                MindCare Connect is a comprehensive digital platform designed to provide accessible, professional mental health services. 
                We connect patients with licensed therapists through a secure, user-friendly interface that prioritizes privacy and quality care.
            </p>
            
            <div class="features-grid">
                <div class="feature-card">
                    <i class="fas fa-users"></i>
                    <h3>For Patients</h3>
                    <p>Find the right therapist, book appointments easily, and access support in a secure environment.</p>
                </div>
                
                <div class="feature-card">
                    <i class="fas fa-user-md"></i>
                    <h3>For Therapists</h3>
                    <p>Expand your practice, manage clients efficiently, and focus on providing quality care.</p>
                </div>
                
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-content">
            <!-- Company Info -->
            <div class="footer-section">
                <h3>MindCare Connect</h3>
                <p>Providing accessible, professional mental health services through secure digital connections.</p>
                <div style="margin-top: 1rem;">
                    <a href="#" style="color: white; margin-right: 1rem; font-size: 1.2rem;"><i class="fab fa-facebook"></i></a>
                    <a href="#" style="color: white; margin-right: 1rem; font-size: 1.2rem;"><i class="fab fa-twitter"></i></a>
                    <a href="#" style="color: white; margin-right: 1rem; font-size: 1.2rem;"><i class="fab fa-linkedin"></i></a>
                    <a href="#" style="color: white; font-size: 1.2rem;"><i class="fab fa-instagram"></i></a>
                </div>
            </div>
            
            <!-- Quick Links -->
            <div class="footer-section">
                <h3>Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="index.php">Home</a></li>
                    <li><a href="#about">About Us</a></li>
                    <li><a href="#features">Features</a></li>
                    <li><a href="signup.php">Sign Up</a></li>
                    <li><a href="login.php">Login</a></li>
                    <li><a href="emergency.php">Emergency Resources</a></li>
                </ul>
            </div>
            
            <!-- Contact Info -->
            <div class="footer-section">
                <h3>Contact Information</h3>
                <ul class="footer-links">
                    <li><i class="fas fa-envelope" style="margin-right: 10px;"></i> support@mindcareconnect.com</li>
                    <li><i class="fas fa-phone" style="margin-right: 10px;"></i> +1 (555) 123-4567</li>
                    <li><i class="fas fa-map-marker-alt" style="margin-right: 10px;"></i> 123 Wellness St, Health City</li>
                </ul>
            </div>
            
            <!-- Legal -->
            <div class="footer-section">
                <h3>Legal & Compliance</h3>
                <ul class="footer-links">
                    <li><a href="#">Privacy Policy</a></li>
                    <li><a href="#">Terms of Service</a></li>
                    <li><a href="#">HIPAA Compliance</a></li>
                    <li><a href="#">Security Information</a></li>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p>&copy; 2024 MindCare Connect. All rights reserved. | <strong>NOT FOR EMERGENCIES</strong> - In crisis? Call 988 or visit <a href="emergency.php" style="color: #ff6b6b;">Emergency Resources</a></p>
        </div>
    </footer>

    <!-- JavaScript for mobile menu -->
    <script>
        // Mobile menu toggle
        document.addEventListener('DOMContentLoaded', function() {
            const mobileMenuBtn = document.createElement('button');
            mobileMenuBtn.innerHTML = '<i class="fas fa-bars"></i>';
            mobileMenuBtn.className = 'mobile-menu-btn';
            mobileMenuBtn.style.cssText = 'display: none; background: none; border: none; font-size: 1.5rem; color: var(--secondary-color); cursor: pointer;';
            
            const navContainer = document.querySelector('.nav-container');
            const navLinks = document.querySelector('.nav-links');
            
            // Insert mobile menu button
            navContainer.insertBefore(mobileMenuBtn, navLinks);
            
            // Toggle mobile menu
            mobileMenuBtn.addEventListener('click', function() {
                navLinks.classList.toggle('active');
            });
            
            // Show mobile menu button on small screens
            function checkScreenSize() {
                if (window.innerWidth <= 768) {
                    mobileMenuBtn.style.display = 'block';
                    navLinks.classList.remove('active');
                } else {
                    mobileMenuBtn.style.display = 'none';
                    navLinks.classList.add('active');
                }
            }
            
            // Initial check
            checkScreenSize();
            
            // Check on resize
            window.addEventListener('resize', checkScreenSize);
            
            // Smooth scrolling for anchor links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();
                    const targetId = this.getAttribute('href');
                    if (targetId === '#') return;
                    
                    const targetElement = document.querySelector(targetId);
                    if (targetElement) {
                        window.scrollTo({
                            top: targetElement.offsetTop - 80,
                            behavior: 'smooth'
                        });
                        
                        // Close mobile menu if open
                        if (window.innerWidth <= 768) {
                            navLinks.classList.remove('active');
                        }
                    }
                });
            });
            
            // Emergency banner animation
            const emergencyBanner = document.querySelector('.emergency-banner');
            if (emergencyBanner) {
                setInterval(() => {
                    emergencyBanner.style.backgroundColor = emergencyBanner.style.backgroundColor === 'rgb(220, 53, 69)' 
                        ? '#ff6b6b' 
                        : '#dc3545';
                }, 3000);
            }
        });
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>