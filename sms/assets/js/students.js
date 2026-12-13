// Students Management JavaScript

// Modal functions
function openAddStudentModal() {
    document.getElementById('addStudentModal').classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

// View student function
function viewStudent(studentId) {
    // This will be populated by PHP
    const studentData = window.studentsData || [];
    const student = studentData.find(s => s.id == studentId);
    
    if (student) {
        const content = `
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <div class="info-item">
                    <span class="material-icons">person</span>
                    <div>
                        <strong>Full Name:</strong><br>
                        ${student.first_name} ${student.last_name}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">badge</span>
                    <div>
                        <strong>Admission Number:</strong><br>
                        ${student.admission_number}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">cake</span>
                    <div>
                        <strong>Date of Birth:</strong><br>
                        ${student.date_of_birth ? new Date(student.date_of_birth).toLocaleDateString() : 'Not set'}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">person</span>
                    <div>
                        <strong>Gender:</strong><br>
                        ${student.gender || 'Not specified'}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">class</span>
                    <div>
                        <strong>Class:</strong><br>
                        ${student.class_name || 'No class assigned'}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">event</span>
                    <div>
                        <strong>Admission Date:</strong><br>
                        ${new Date(student.admission_date).toLocaleDateString()}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">info</span>
                    <div>
                        <strong>Status:</strong><br>
                        <span class="status-chip ${student.status}">${student.status.charAt(0).toUpperCase() + student.status.slice(1)}</span>
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">family_restroom</span>
                    <div>
                        <strong>Parents:</strong><br>
                        ${student.parents || 'No parents assigned'}
                    </div>
                </div>
            </div>
            ${student.address ? `
                <div style="margin-bottom: 20px;">
                    <strong>Address:</strong><br>
                    <div style="background: #f8f9fa; padding: 12px; border-radius: 4px; margin-top: 8px;">
                        ${student.address}
                    </div>
                </div>
            ` : ''}
            ${student.medical_info ? `
                <div style="margin-bottom: 20px;">
                    <strong>Medical Information:</strong><br>
                    <div style="background: #fff3e0; padding: 12px; border-radius: 4px; margin-top: 8px; border-left: 4px solid #f57c00;">
                        ${student.medical_info}
                    </div>
                </div>
            ` : ''}
        `;
        
        document.getElementById('studentDetailsContent').innerHTML = content;
        document.getElementById('viewStudentModal').classList.add('show');
    }
}

// Edit student function
function editStudent(studentId) {
    const studentData = window.studentsData || [];
    const student = studentData.find(s => s.id == studentId);
    
    if (student) {
        // Populate edit form
        document.getElementById('edit_student_id').value = student.id;
        document.getElementById('edit_admission_number').value = student.admission_number;
        document.getElementById('edit_first_name').value = student.first_name;
        document.getElementById('edit_last_name').value = student.last_name;
        document.getElementById('edit_date_of_birth').value = student.date_of_birth || '';
        document.getElementById('edit_gender').value = student.gender || '';
        document.getElementById('edit_class_id').value = student.class_id || '';
        document.getElementById('edit_address').value = student.address || '';
        document.getElementById('edit_medical_info').value = student.medical_info || '';
        document.getElementById('edit_status').value = student.status || 'active';
        
        // Show modal
        document.getElementById('editStudentModal').classList.add('show');
    }
}

// Delete student function
function deleteStudent(studentId, studentName) {
    if (confirm(`Are you sure you want to delete student "${studentName}"?\n\nThis will also remove their parent accounts if they have no other children in the school.\n\nThis action cannot be undone.`)) {
        // Create form and submit
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_student';
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'student_id';
        idInput.value = studentId;
        
        form.appendChild(actionInput);
        form.appendChild(idInput);
        document.body.appendChild(form);
        form.submit();
    }
}

// Close modal when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.modal.show').forEach(modal => {
            modal.classList.remove('show');
        });
    }
});