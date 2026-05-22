<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emergency Resources - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
</head>
<body>
    <!-- Emergency Banner (Emphasized) -->
    <div class="emergency-banner" style="background: linear-gradient(90deg, #dc3545, #ff0000); animation: blink 1s infinite; font-size: 16px;">
        <i class="fas fa-exclamation-triangle" style="font-size: 18px;"></i>
        <span><strong>EMERGENCY ALERT:</strong> If you are in immediate danger, call 911 or your local emergency number NOW.</span>
    </div>

    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="nav-logo" style="text-decoration: none;">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>
            <ul class="nav-links">
                <li><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                <li><a href="login.php"><i class="fas fa-sign-in-alt"></i> Login</a></li>
            </ul>
        </div>
    </nav>

    <!-- Emergency Container -->
    <div class="emergency-container">
        <div class="emergency-alert">
            <i class="fas fa-exclamation-circle"></i>
            <h1>CRISIS SUPPORT RESOURCES</h1>
            <p><strong>MindCare Connect is NOT an emergency service.</strong> If you are experiencing a life-threatening emergency, please use the resources below immediately.</p>
        </div>

        <!-- Immediate Help Section -->
        <div style="margin-bottom: 2.5rem;">
            <h2 style="color: var(--danger-color); margin-bottom: 1.5rem; border-bottom: 2px solid var(--danger-color); padding-bottom: 0.5rem;">
                <i class="fas fa-phone-alt"></i> IMMEDIATE HELP LINES
            </h2>
            
            <div class="resource-card">
                <h3>National Suicide Prevention Lifeline</h3>
                <p>24/7 free and confidential support for people in distress</p>
                <div class="phone">988 or 1-800-273-8255</div>
                <a href="tel:988" class="btn btn-danger" style="margin-top: 0.5rem;">
                    <i class="fas fa-phone"></i> CALL 988 NOW
                </a>
            </div>
            
            <div class="resource-card">
                <h3>Crisis Text Line</h3>
                <p>Free 24/7 support for any crisis via text message</p>
                <div class="phone">Text HOME to 741741</div>
                <a href="sms:741741" class="btn btn-danger" style="margin-top: 0.5rem;">
                    <i class="fas fa-sms"></i> TEXT 741741
                </a>
            </div>
            
            <div class="resource-card">
                <h3>Emergency Services</h3>
                <p>For immediate, life-threatening emergencies</p>
                <div class="phone">911 or Your Local Emergency Number</div>
                <a href="tel:911" class="btn btn-danger" style="margin-top: 0.5rem;">
                    <i class="fas fa-ambulance"></i> CALL 911
                </a>
            </div>
        </div>

        <!-- Additional Resources -->
        <div style="margin-bottom: 2.5rem;">
            <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem; border-bottom: 2px solid var(--secondary-color); padding-bottom: 0.5rem;">
                <i class="fas fa-hands-helping"></i> ADDITIONAL RESOURCES
            </h2>
            
            <div class="resource-card" style="border-left-color: var(--secondary-color);">
                <h3>Veterans Crisis Line</h3>
                <p>Confidential support for Veterans and their families</p>
                <div class="phone">1-800-273-8255 (Press 1) or Text 838255</div>
                <a href="tel:18002738255" class="btn btn-secondary">
                    <i class="fas fa-phone"></i> Call Veterans Line
                </a>
            </div>
            
            <div class="resource-card" style="border-left-color: var(--secondary-color);">
                <h3>Disaster Distress Helpline</h3>
                <p>24/7 crisis counseling for emotional distress related to disasters</p>
                <div class="phone">1-800-985-5990</div>
                <a href="tel:18009855990" class="btn btn-secondary">
                    <i class="fas fa-phone"></i> Call Disaster Line
                </a>
            </div>
            
            <div class="resource-card" style="border-left-color: var(--secondary-color);">
                <h3>Substance Abuse and Mental Health Services Administration (SAMHSA)</h3>
                <p>National helpline for treatment referral and information</p>
                <div class="phone">1-800-662-HELP (4357)</div>
                <a href="tel:18006624357" class="btn btn-secondary">
                    <i class="fas fa-phone"></i> Call SAMHSA
                </a>
            </div>
        </div>

        <!-- International Resources -->
        <div style="margin-bottom: 2.5rem;">
            <h2 style="color: var(--primary-color); margin-bottom: 1.5rem; border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
                <i class="fas fa-globe-americas"></i> INTERNATIONAL RESOURCES
            </h2>
            
            <div class="resource-card" style="border-left-color: var(--primary-color);">
                <h3>International Association for Suicide Prevention</h3>
                <p>Worldwide crisis centers and resources</p>
                <a href="https://www.iasp.info/resources/Crisis_Centres/" target="_blank" class="btn btn-primary">
                    <i class="fas fa-external-link-alt"></i> Find Local Resources
                </a>
            </div>
            
            <div class="resource-card" style="border-left-color: var(--primary-color);">
                <h3>Befrienders Worldwide</h3>
                <p>Emotional support in 70+ countries</p>
                <a href="https://www.befrienders.org/" target="_blank" class="btn btn-primary">
                    <i class="fas fa-external-link-alt"></i> Visit Website
                </a>
            </div>
        </div>

        <!-- Important Notice -->
        <div style="background-color: #fff3cd; border: 2px solid #ffeaa7; border-radius: var(--border-radius); padding: 1.5rem; margin: 2rem 0;">
            <h3 style="color: #856404; margin-bottom: 1rem;">
                <i class="fas fa-info-circle"></i> IMPORTANT NOTICE
            </h3>
            <p style="color: #856404;">
                <strong>MindCare Connect is designed for non-emergency mental health support.</strong> 
                Our platform connects users with licensed therapists for scheduled appointments, 
                but we are NOT equipped to handle crisis situations. If you are experiencing 
                thoughts of harming yourself or others, please use the emergency resources 
                above immediately.
            </p>
            <p style="color: #856404; margin-top: 1rem;">
                <strong>Remember:</strong> You are not alone. Help is available, and recovery is possible. 
                Reaching out for help is a sign of strength.
            </p>
        </div>

        <!-- Return to Platform -->
        <div style="text-align: center; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid #eee;">
            <p style="margin-bottom: 1rem;">If you are NOT in crisis and would like to access our regular services:</p>
            <a href="index.php" class="btn btn-primary">
                <i class="fas fa-home"></i> Return to Home Page
            </a>
            <a href="login.php" class="btn btn-secondary">
                <i class="fas fa-sign-in-alt"></i> Login to Your Account
            </a>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer" style="margin-top: 3rem;">
        <div class="footer-content">
            <div class="footer-section">
                <h3>Crisis Support</h3>
                <p>These resources are available 24/7 for immediate help.</p>
            </div>
            
            <div class="footer-section">
                <h3>Remember</h3>
                <ul class="footer-links">
                    <li>Your life matters</li>
                    <li>Help is available</li>
                    <li>Recovery is possible</li>
                </ul>
            </div>
            
            <div class="footer-section">
                <h3>Quick Emergency Numbers</h3>
                <ul class="footer-links">
                    <li><strong>Suicide Prevention:</strong> 988</li>
                    <li><strong>Crisis Text:</strong> 741741</li>
                    <li><strong>Emergency:</strong> 911</li>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p style="color: var(--danger-color); font-weight: 600;">
                <i class="fas fa-exclamation-triangle"></i> 
                EMERGENCY RESOURCES PAGE • NOT A SUBSTITUTE FOR EMERGENCY CARE • 
                <i class="fas fa-exclamation-triangle"></i>
            </p>
            <p style="color: #b3b3b3; margin-top: 0.5rem;">
                &copy; 2024 MindCare Connect • This page provides external emergency resources
            </p>
        </div>
    </footer>

    <style>
        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }
        
        .resource-card .btn {
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
        }
        
        .phone {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--danger-color);
            margin: 0.5rem 0;
            padding: 0.5rem;
            background-color: #f8f9fa;
            border-radius: var(--border-radius);
            display: inline-block;
        }
    </style>

    <script>
        // Auto-dial prompt for emergency numbers
        document.querySelectorAll('.btn-danger').forEach(button => {
            if (button.getAttribute('href') && button.getAttribute('href').startsWith('tel:')) {
                button.addEventListener('click', function(e) {
                    if (!confirm('Are you sure you want to call this emergency number? This will dial immediately.')) {
                        e.preventDefault();
                    }
                });
            }
        });
        
        // Blinking effect for emergency banner
        const banner = document.querySelector('.emergency-banner');
        setInterval(() => {
            banner.style.animation = 'none';
            setTimeout(() => {
                banner.style.animation = 'blink 1s infinite';
            }, 10);
        }, 5000);
        
        // Display current time for reference
        function updateTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString();
            const dateString = now.toLocaleDateString();
            
            const timeDisplay = document.createElement('div');
            timeDisplay.id = 'currentTime';
            timeDisplay.style.cssText = 'text-align: center; margin: 1rem 0; color: var(--gray-color); font-size: 0.9rem;';
            timeDisplay.innerHTML = `<i class="fas fa-clock"></i> Current Time: ${timeString} • ${dateString}`;
            
            const container = document.querySelector('.emergency-container');
            if (!document.getElementById('currentTime')) {
                container.insertBefore(timeDisplay, container.firstChild);
            } else {
                document.getElementById('currentTime').innerHTML = `<i class="fas fa-clock"></i> Current Time: ${timeString} • ${dateString}`;
            }
        }
        
        updateTime();
        setInterval(updateTime, 60000); // Update every minute
        
        // Emergency contact information storage (for quick access)
        const emergencyContacts = {
            '988': 'National Suicide Prevention Lifeline',
            '911': 'Emergency Services',
            '741741': 'Crisis Text Line'
        };
        
        // Add quick dial buttons
        document.addEventListener('DOMContentLoaded', function() {
            const quickDialDiv = document.createElement('div');
            quickDialDiv.style.cssText = 'text-align: center; margin: 1.5rem 0; padding: 1rem; background: #f8f9fa; border-radius: var(--border-radius);';
            quickDialDiv.innerHTML = '<h4 style="margin-bottom: 1rem; color: var(--danger-color);"><i class="fas fa-phone"></i> Quick Emergency Dial</h4>';
            
            for (const [number, service] of Object.entries(emergencyContacts)) {
                const btn = document.createElement('a');
                btn.href = `tel:${number}`;
                btn.className = 'btn btn-danger';
                btn.style.margin = '0.3rem';
                btn.innerHTML = `<i class="fas fa-phone"></i> ${service}: ${number}`;
                quickDialDiv.appendChild(btn);
            }
            
            const container = document.querySelector('.emergency-container');
            const alertDiv = document.querySelector('.emergency-alert');
            container.insertBefore(quickDialDiv, alertDiv.nextSibling);
        });
    </script>
</body>
</html>