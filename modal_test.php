<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modal Diagnostic Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .modal { z-index: 99999 !important; }
        .modal-backdrop { z-index: 99998 !important; }
        .modal-dialog { z-index: 100000 !important; }
        .modal-content { z-index: 100001 !important; }
    </style>
</head>
<body>
    <div class="container mt-5">
        <h2>Modal Diagnostic Test</h2>
        
        <div class="alert alert-info">
            <h5>Test Steps:</h5>
            <ol>
                <li>Click "Test Modal" button</li>
                <li>Check if modal appears</li>
                <li>Check browser console for errors</li>
                <li>Try closing modal</li>
            </ol>
        </div>

        <button class="btn btn-primary" onclick="testModal()">
            <i class="fas fa-eye"></i> Test Modal
        </button>

        <div class="mt-4">
            <h5>Diagnostic Results:</h5>
            <div id="results"></div>
        </div>
    </div>

    <!-- Test Modal -->
    <div class="modal fade" id="testModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Test Modal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h4>Modal Content is Visible!</h4>
                    <p>If you can see this, the modal is working.</p>
                    <div class="alert alert-success">
                        <strong>Success!</strong> Modal content is displaying properly.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function log(message) {
            const results = document.getElementById('results');
            const timestamp = new Date().toLocaleTimeString();
            results.innerHTML += `<div class="alert alert-dismissible alert-info fade show">
                <strong>${timestamp}:</strong> ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>`;
        }

        function testModal() {
            log('Starting modal test...');
            
            // Test 1: Check if Bootstrap is loaded
            if (typeof bootstrap === 'undefined') {
                log('❌ Bootstrap is NOT loaded');
                return;
            } else {
                log('✅ Bootstrap is loaded');
            }
            
            // Test 2: Check if modal element exists
            const modalElement = document.getElementById('testModal');
            if (!modalElement) {
                log('❌ Modal element NOT found');
                return;
            } else {
                log('✅ Modal element found');
            }
            
            // Test 3: Try to create Bootstrap modal
            try {
                const modal = new bootstrap.Modal(modalElement);
                log('✅ Bootstrap modal created successfully');
                
                // Test 4: Show modal
                modal.show();
                log('✅ Modal.show() called');
                
                // Test 5: Check if modal is visible after delay
                setTimeout(() => {
                    const isVisible = modalElement.classList.contains('show');
                    const hasBackdrop = document.querySelector('.modal-backdrop');
                    
                    log(`Modal visible: ${isVisible}`);
                    log(`Backdrop exists: ${!!hasBackdrop}`);
                    
                    if (isVisible && hasBackdrop) {
                        log('🎉 SUCCESS: Modal is working perfectly!');
                    } else {
                        log('⚠️ ISSUE: Modal not visible or no backdrop');
                        
                        // Try manual show
                        modalElement.style.display = 'block';
                        modalElement.classList.add('show');
                        log('🔧 Applied manual display fix');
                    }
                }, 500);
                
            } catch (error) {
                log(`❌ ERROR: ${error.message}`);
                
                // Fallback: Show manually
                modalElement.style.display = 'block';
                modalElement.classList.add('show');
                document.body.classList.add('modal-open');
                
                // Create backdrop manually
                const backdrop = document.createElement('div');
                backdrop.className = 'modal-backdrop';
                backdrop.style.cssText = 'position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999;';
                document.body.appendChild(backdrop);
                
                log('🔧 Applied manual fallback');
            }
        }
    </script>
</body>
</html>
