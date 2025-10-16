<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gym Membership Renewal</title>
    <link rel="stylesheet" href="renewal.css">
</head>
<body>
    <div class="container">
        <div class="form-container">
            <h1>Membership Renewal Form</h1>
            
            <form id="renewalForm">
                <div class="section-title">Personal Details</div>
                
                <div class="form-group">
                    <label for="memberId">Member ID:</label>
                    <input type="text" id="memberId" name="memberId" required>
                </div>
                
                <div class="section-title">Physical Metrics (for BMI Calculation)</div>
                
                <div class="form-group">
                    <label for="height">Height (cm):</label>
                    <input type="number" id="height" name="height" min="1" step="0.01" required>
                </div>
                
                <div class="form-group">
                    <label for="weight">Weight (kg):</label>
                    <input type="number" id="weight" name="weight" min="1" step="0.1" required>
                </div>
                
                <div class="form-group">
                    <div class="bmi-display">
                        BMI: <span id="bmiValue">--</span>
                    </div>
                </div>
                
                <div class="section-title">Membership Details</div>
                
                <div class="form-group">
                    <label>Membership Type:</label>
                    <div class="radio-group">
                        <label class="radio-option">
                            <input type="radio" name="membershipType" value="standard" required>
                            Standard (₱1,500)
                        </label>
                        <label class="radio-option">
                            <input type="radio" name="membershipType" value="premium">
                            Premium (₱2,500)
                        </label>
                        <label class="radio-option">
                            <input type="radio" name="membershipType" value="student">
                            Student (₱1000)
                        </label>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Payment Method:</label>
                    <div class="payment-options">
                        <label class="payment-option">
                            <input type="radio" name="paymentMethod" value="gcash" required>
                            GCash
                        </label>
                        <label class="payment-option">
                            <input type="radio" name="paymentMethod" value="cash">
                            Cash
                        </label>
                    </div>
                </div>
                
                <button type="submit" id="submitBtn">Renew Membership</button>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('renewalForm');
            const heightInput = document.getElementById('height');
            const weightInput = document.getElementById('weight');
            const bmiValue = document.getElementById('bmiValue');
            const submitBtn = document.getElementById('submitBtn');

            // Calculate BMI live
            function calculateBMI() {
                if (!heightInput.value || !weightInput.value) {
                    bmiValue.textContent = '--';
                    return;
                }
                const height = parseFloat(heightInput.value);
                const weight = parseFloat(weightInput.value);
                const bmi = weight / Math.pow(height / 100, 2);
                bmiValue.textContent = bmi.toFixed(1);
            }
            heightInput.addEventListener('input', calculateBMI);
            weightInput.addEventListener('input', calculateBMI);

            // Submit to PHP
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                submitBtn.textContent = 'Processing...';
                submitBtn.disabled = true;

                const formData = new FormData(form);

                fetch('mrSer.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === "success") {
                        alert(data.message + " (BMI: " + data.bmi + ")");
                        form.reset();
                        bmiValue.textContent = '--';
                    } else {
                        alert("Error: " + data.message);
                    }
                })
                .catch(err => {
                    alert("Request failed: " + err);
                })
                .finally(() => {
                    submitBtn.textContent = 'Renew Membership';
                    submitBtn.disabled = false;
                });
            });
        });
    </script>
</body>
</html>
