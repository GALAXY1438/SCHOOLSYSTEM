<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'add_component':
            try {
                $component_name = sanitize($_POST['component_name']);
                $component_key = strtolower(str_replace(' ', '_', $component_name));
                $description = sanitize($_POST['description']);
                $is_required = isset($_POST['is_required']) ? 1 : 0;
                $display_order = (int)$_POST['display_order'];
                
                $stmt = $db->prepare("
                    INSERT INTO fee_component_types 
                    (component_name, component_key, description, is_required, display_order, is_active)
                    VALUES (?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$component_name, $component_key, $description, $is_required, $display_order]);
                
                $message = "Fee component added successfully!";
                $message_type = 'success';
                header("Location: manage_fee_components.php?success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'update_component':
            try {
                $component_id = (int)$_POST['component_id'];
                $component_name = sanitize($_POST['component_name']);
                $description = sanitize($_POST['description']);
                $is_required = isset($_POST['is_required']) ? 1 : 0;
                $display_order = (int)$_POST['display_order'];
                
                $stmt = $db->prepare("
                    UPDATE fee_component_types SET
                        component_name = ?,
                        description = ?,
                        is_required = ?,
                        display_order = ?
                    WHERE id = ?
                ");
                $stmt->execute([$component_name, $description, $is_required, $display_order, $component_id]);
                
                $message = "Fee component updated successfully!";
                $message_type = 'success';
                header("Location: manage_fee_components.php?success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_component':
            try {
                $component_id = (int)$_POST['component_id'];
                
                // Simply delete the component
                // Note: This won't affect existing fee structures as they store amounts directly
                $stmt = $db->prepare("DELETE FROM fee_component_types WHERE id = ?");
                $stmt->execute([$component_id]);
                
                $message = "Fee component deleted successfully!";
                $message_type = 'success';
                header("Location: manage_fee_components.php?success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'toggle_status':
            try {
                $component_id = (int)$_POST['component_id'];
                $is_active = (int)$_POST['is_active'];
                
                $stmt = $db->prepare("UPDATE fee_component_types SET is_active = ? WHERE id = ?");
                $stmt->execute([$is_active, $component_id]);
                
                $message = "Component status updated!";
                $message_type = 'success';
                header("Location: manage_fee_components.php?success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

// Fetch all fee components
$components = $db->query("
    SELECT * FROM fee_component_types 
    ORDER BY display_order, component_name
")->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Manage Fee Components";
include 'includes/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Roboto', 'Segoe UI', sans-serif;
    background: #f5f5f5;
}

.components-container {
    padding: 0;
    max-width: 100%;
    margin: 0;
}

.page-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 32px 40px;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.page-header-content h2 {
    font-size: 32px;
    font-weight: 400;
    margin-bottom: 8px;
}

.page-header-content p {
    font-size: 16px;
    opacity: 0.95;
}

.header-actions {
    display: flex;
    gap: 12px;
}

.btn {
    padding: 10px 20px;
    border-radius: 4px;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-decoration: none;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-white {
    background: white;
    color: #1976d2;
}

.btn-white:hover {
    background: #f5f5f5;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

.btn-primary {
    background: #1976d2;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.content-wrapper {
    padding: 24px 40px;
}

.alert {
    padding: 16px 24px;
    border-radius: 4px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.alert-success {
    background: #4caf50;
    color: white;
}

.alert-error {
    background: #f44336;
    color: white;
}

.material-card {
    background: white;
    border-radius: 4px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    overflow: hidden;
}

.card-header {
    padding: 24px 32px;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.card-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.card-title h3 {
    font-size: 20px;
    font-weight: 500;
    color: #212121;
}

.card-title .material-icons {
    color: #1976d2;
    font-size: 28px;
}

.card-body {
    padding: 32px;
}

.form-row {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 24px;
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 0;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 500;
    color: #757575;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.form-control {
    width: 100%;
    padding: 16px;
    border: none;
    border-bottom: 2px solid #e0e0e0;
    background: #fafafa;
    font-size: 16px;
    transition: all 0.2s;
    font-family: inherit;
    border-radius: 4px 4px 0 0;
}

.form-control:focus {
    outline: none;
    border-bottom-color: #1976d2;
    background: #fff;
}

.form-control::placeholder {
    color: #9e9e9e;
}

.form-hint {
    display: block;
    font-size: 12px;
    color: #757575;
    margin-top: 6px;
}

textarea.form-control {
    resize: vertical;
    min-height: 100px;
    border: 1px solid #e0e0e0;
}

textarea.form-control:focus {
    border-color: #1976d2;
}

.checkbox-group {
    padding: 16px;
    background: #f5f5f5;
    border-radius: 4px;
    margin-bottom: 24px;
}

.checkbox-label {
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
}

.checkbox-label input[type="checkbox"] {
    width: 20px;
    height: 20px;
    cursor: pointer;
    accent-color: #1976d2;
}

.checkbox-label span {
    font-size: 14px;
    color: #424242;
}

.components-list {
    padding: 0;
}

.component-item {
    display: flex;
    align-items: center;
    padding: 24px 32px;
    border-bottom: 1px solid #f5f5f5;
    transition: all 0.2s;
}

.component-item:hover {
    background: #fafafa;
}

.component-item:last-child {
    border-bottom: none;
}

.order-badge {
    background: #1976d2;
    color: white;
    padding: 8px 16px;
    border-radius: 4px;
    font-size: 16px;
    font-weight: 500;
    min-width: 60px;
    text-align: center;
}

.component-info {
    flex: 1;
    margin-left: 24px;
}

.component-name {
    font-size: 18px;
    font-weight: 500;
    color: #212121;
    margin-bottom: 6px;
}

.component-description {
    font-size: 14px;
    color: #757575;
    margin-bottom: 12px;
    line-height: 1.6;
}

.component-meta {
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
}

.chip {
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.chip-required {
    background: #e3f2fd;
    color: #1976d2;
}

.chip-optional {
    background: #f3e5f5;
    color: #7b1fa2;
}

.chip-active {
    background: #e8f5e9;
    color: #4caf50;
}

.chip-inactive {
    background: #ffebee;
    color: #f44336;
}

.component-key {
    color: #757575;
    font-size: 12px;
    font-family: 'Courier New', monospace;
    background: #f5f5f5;
    padding: 4px 8px;
    border-radius: 4px;
}

.component-actions {
    display: flex;
    gap: 8px;
}

.icon-btn {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    border: none;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    background: transparent;
}

.icon-btn:hover {
    background: rgba(0,0,0,0.04);
}

.icon-btn .material-icons {
    font-size: 20px;
}

.icon-btn-edit {
    color: #ff9800;
}

.icon-btn-toggle {
    color: #4caf50;
}

.icon-btn-toggle.inactive {
    color: #9e9e9e;
}

.icon-btn-delete {
    color: #f44336;
}

.empty-state {
    text-align: center;
    padding: 80px 40px;
}

.empty-state .material-icons {
    font-size: 96px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.empty-state p {
    color: #9e9e9e;
    font-size: 16px;
}

.count-badge {
    background: #1976d2;
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 500;
}

@media (max-width: 768px) {
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .content-wrapper {
        padding: 16px 20px;
    }
    
    .page-header {
        padding: 24px 20px;
    }
    
    .card-body {
        padding: 20px;
    }
    
    .component-item {
        padding: 16px 20px;
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }
    
    .component-info {
        margin-left: 0;
    }
}

/* Compact monochrome layout */
.page-header {
    background: var(--mono-surface) !important;
    background-image: none !important;
    color: var(--mono-text) !important;
    padding: 16px 18px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
}
.page-header-content h2 { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin-bottom: 2px !important; }
.page-header-content p { font-size: 12.5px !important; color: var(--mono-muted) !important; opacity: 1 !important; }
.card-header { padding: 12px 16px !important; border-bottom: 1px solid var(--mono-border) !important; }
.card-title { gap: 8px !important; }
.card-title h3 { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.card-title .material-icons { font-size: 18px !important; color: var(--mono-muted) !important; }
.card-body { padding: 16px !important; }
.form-row { gap: 12px !important; margin-bottom: 12px !important; }
.order-badge {
    background: var(--mono-surface-2) !important;
    color: var(--mono-text) !important;
    border: 1px solid var(--mono-border) !important;
    padding: 2px 10px !important;
    border-radius: 999px !important;
    font-size: 11.5px !important;
    font-weight: 600 !important;
    min-width: 36px !important;
}
.component-item { padding: 10px 16px !important; }
</style>

<div class="components-container">
    <!-- Header -->
    <div class="page-header">
        <div class="page-header-content">
            <h2>Fee Component Types</h2>
            <p>Manage the types of fees that can be charged (Tuition, Transport, Uniform, Lab Fee, etc.)</p>
        </div>
        <div class="header-actions">
            <a href="finance.php?tab=components" class="btn btn-white">
                <span class="material-icons">arrow_back</span>
                Back to Finance
            </a>
        </div>
    </div>

    <div class="content-wrapper">
        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success">
                <span class="material-icons">check_circle</span>
                <?php echo htmlspecialchars($_GET['success']); ?>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Add New Component Form -->
        <div class="material-card">
            <div class="card-header">
                <div class="card-title">
                    <span class="material-icons">add_circle</span>
                    <h3>Add New Fee Component Type</h3>
                </div>
            </div>
            
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add_component">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Component Name *</label>
                            <input type="text" name="component_name" class="form-control" 
                                   placeholder="e.g., Uniform Fee, Lab Fee, Computer Fee" required>
                            <small class="form-hint">This will appear on forms and reports</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Display Order *</label>
                            <input type="number" name="display_order" class="form-control" 
                                   value="<?php echo count($components) + 1; ?>" min="1" required>
                            <small class="form-hint">Order in which it appears (1 = first)</small>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-bottom: 24px;">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="3" 
                                  placeholder="Brief description of this fee component (e.g., 'School uniform and PE kit')"></textarea>
                        <small class="form-hint">Helps users understand what this fee covers</small>
                    </div>
                    
                    <div class="checkbox-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="is_required">
                            <span>Mark as required (must be filled when creating fee structures)</span>
                        </label>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <span class="material-icons">add</span>
                        Add Component Type
                    </button>
                </form>
            </div>
        </div>

        <!-- Existing Components -->
        <div class="material-card">
            <div class="card-header">
                <div class="card-title">
                    <span class="material-icons">list</span>
                    <h3>Existing Fee Component Types</h3>
                </div>
                <span class="count-badge"><?php echo count($components); ?></span>
            </div>
            
            <div class="components-list">
                <?php if (empty($components)): ?>
                    <div class="empty-state">
                        <span class="material-icons">category</span>
                        <p>No fee component types created yet</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($components as $component): ?>
                        <div class="component-item">
                            <span class="order-badge">#<?php echo $component['display_order']; ?></span>
                            
                            <div class="component-info">
                                <h4 class="component-name"><?php echo htmlspecialchars($component['component_name']); ?></h4>
                                <?php if ($component['description']): ?>
                                    <p class="component-description"><?php echo htmlspecialchars($component['description']); ?></p>
                                <?php endif; ?>
                                <div class="component-meta">
                                    <span class="chip <?php echo $component['is_required'] ? 'chip-required' : 'chip-optional'; ?>">
                                        <?php echo $component['is_required'] ? 'Required' : 'Optional'; ?>
                                    </span>
                                    <span class="chip <?php echo $component['is_active'] ? 'chip-active' : 'chip-inactive'; ?>">
                                        <?php echo $component['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                    <span class="component-key">
                                        <?php echo htmlspecialchars($component['component_key']); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="component-actions">
                                <button onclick="editComponent(<?php echo $component['id']; ?>)" 
                                        class="icon-btn icon-btn-edit"
                                        title="Edit component">
                                    <span class="material-icons">edit</span>
                                </button>
                                
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Toggle status for this component?');">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="component_id" value="<?php echo $component['id']; ?>">
                                    <input type="hidden" name="is_active" value="<?php echo $component['is_active'] ? 0 : 1; ?>">
                                    <button type="submit" 
                                            class="icon-btn icon-btn-toggle <?php echo $component['is_active'] ? '' : 'inactive'; ?>"
                                            title="<?php echo $component['is_active'] ? 'Deactivate' : 'Activate'; ?> component">
                                        <span class="material-icons"><?php echo $component['is_active'] ? 'visibility' : 'visibility_off'; ?></span>
                                    </button>
                                </form>
                                
                                <button onclick="deleteComponent(<?php echo $component['id']; ?>)" 
                                        class="icon-btn icon-btn-delete"
                                        title="Delete component">
                                    <span class="material-icons">delete</span>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
// Store all components data for editing
const componentsData = <?php echo json_encode($components); ?>;

function editComponent(componentId) {
    // Find the component data
    const component = componentsData.find(c => c.id == componentId);
    if (!component) {
        alert('Component not found');
        return;
    }
    
    // Change form action to update
    const form = document.querySelector('form[action=""]');
    const actionInput = form.querySelector('input[name="action"]');
    actionInput.value = 'update_component';
    
    // Add hidden component_id field if it doesn't exist
    let componentIdInput = form.querySelector('input[name="component_id"]');
    if (!componentIdInput) {
        componentIdInput = document.createElement('input');
        componentIdInput.type = 'hidden';
        componentIdInput.name = 'component_id';
        form.appendChild(componentIdInput);
    }
    componentIdInput.value = componentId;
    
    // Populate form fields
    form.querySelector('input[name="component_name"]').value = component.component_name;
    form.querySelector('input[name="display_order"]').value = component.display_order;
    form.querySelector('textarea[name="description"]').value = component.description || '';
    form.querySelector('input[name="is_required"]').checked = component.is_required == 1;
    
    // Change button text
    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.innerHTML = '<span class="material-icons">save</span> Update Component Type';
    submitBtn.style.background = '#f57c00';
    
    // Add cancel button if it doesn't exist
    let cancelBtn = form.querySelector('.btn-cancel');
    if (!cancelBtn) {
        cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'btn btn-cancel';
        cancelBtn.innerHTML = '<span class="material-icons">close</span> Cancel';
        cancelBtn.style.background = '#757575';
        cancelBtn.style.color = 'white';
        cancelBtn.style.marginLeft = '10px';
        cancelBtn.onclick = resetForm;
        submitBtn.parentNode.insertBefore(cancelBtn, submitBtn.nextSibling);
    }
    
    // Scroll to form
    window.scrollTo({ top: 0, behavior: 'smooth' });
    
    // Highlight form
    const cardBody = form.closest('.card-body');
    cardBody.style.border = '2px solid #f57c00';
    setTimeout(() => {
        cardBody.style.border = '';
    }, 2000);
}

function resetForm() {
    const form = document.querySelector('form[action=""]');
    form.reset();
    
    // Reset action to add
    form.querySelector('input[name="action"]').value = 'add_component';
    
    // Remove component_id if exists
    const componentIdInput = form.querySelector('input[name="component_id"]');
    if (componentIdInput) {
        componentIdInput.remove();
    }
    
    // Reset button
    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.innerHTML = '<span class="material-icons">add</span> Add Component Type';
    submitBtn.style.background = '';
    
    // Remove cancel button
    const cancelBtn = form.querySelector('.btn-cancel');
    if (cancelBtn) {
        cancelBtn.remove();
    }
}

function deleteComponent(componentId) {
    if (confirm('Are you sure you want to delete this fee component type?\n\nNote: This will remove it from the form, but existing fee structures will not be affected.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_component">
            <input type="hidden" name="component_id" value="${componentId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script></script>

<?php include 'includes/footer.php'; ?>
