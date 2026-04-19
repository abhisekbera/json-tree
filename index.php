<?php
$jsonFile = 'tree.json';

// 1. Initialize JSON
if (!file_exists($jsonFile)) {
    $initialData = ["id" => 1, "name" => "Root", "value" => "Initial content...", "children" => []];
    file_put_contents($jsonFile, json_encode($initialData, JSON_PRETTY_PRINT));
}

$tree = json_decode(file_get_contents($jsonFile), true);

// --- RECURSIVE HELPER FUNCTIONS ---
function editNode(&$node, $id, $newName, $newValue) {
    if ($node['id'] == $id) { 
        $node['name'] = $newName; 
        $node['value'] = $newValue; 
        return true; 
    }
    foreach ($node['children'] as &$child) { 
        if (editNode($child, $id, $newName, $newValue)) return true; 
    }
    return false;
}

function deleteNode(&$node, $id) {
    foreach ($node['children'] as $key => &$child) {
        if ($child['id'] == $id) { 
            unset($node['children'][$key]); 
            $node['children'] = array_values($node['children']); 
            return true; 
        }
        if (deleteNode($child, $id)) return true;
    }
    return false;
}

function addNode(&$node, $parentId, $newNode) {
    if ($node['id'] == $parentId) { 
        $node['children'][] = $newNode; 
        return true; 
    }
    foreach ($node['children'] as &$child) { 
        if (addNode($child, $parentId, $newNode)) return true; 
    }
    return false;
}

// --- HANDLE AJAX ACTIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $targetId = $_POST['node_id'];

    if ($action === 'edit') {
        editNode($tree, $targetId, $_POST['name'], $_POST['value']);
    } elseif ($action === 'delete') {
        deleteNode($tree, $targetId);
    } elseif ($action === 'add') {
        $newNode = ["id" => time(), "name" => $_POST['name'], "value" => $_POST['value'], "children" => []];
        addNode($tree, $targetId, $newNode);
    }

    file_put_contents($jsonFile, json_encode($tree, JSON_PRETTY_PRINT));
    header('Content-Type: application/json');
    echo json_encode(['status' => 'success']);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tree Manager - Default Collapsed</title>
    <script src="js/jquery-3.7.1.min.js"></script>
    <script defer src="js/alpine.min.js"></script>
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f8fafc; padding: 2rem; color: #1e293b; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        ul { list-style: none; padding-left: 1.5rem; border-left: 2px solid #f1f5f9; }
        li { margin-top: 1rem; }
        .node-card { display: flex; align-items: flex-start; gap: 12px; background: white; border: 1px solid #e2e8f0; padding: 12px; border-radius: 8px; position: relative; }
        .node-content { flex-grow: 1; }
        .node-name { font-weight: 700; display: block; margin-bottom: 4px; }
        .node-value { font-size: 0.85rem; color: #64748b; white-space: pre-wrap; background: #f8fafc; padding: 6px; border-radius: 4px; border: 1px solid #f1f5f9; max-height: 100px; overflow-y: auto; }
        
        .btn { cursor: pointer; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; }
        .btn-add { background: #10b981; color: white; }
        .btn-edit { background: #3b82f6; color: white; }
        .btn-del { background: #ef4444; color: white; }
        .btn-toggle { background: #f1f5f9; color: #64748b; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; padding: 0; transition: transform 0.2s; }
        
        .rotate-neg-90 { transform: rotate(-90deg); }

        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.6); display: flex; align-items: center; justify-content: center; z-index: 50; }
        .modal-content { background: white; padding: 2rem; border-radius: 12px; width: 80%; max-width: 90%; }
        .modal-content textarea { width: 100%; height: 300px; padding: 8px; margin: 10px 0; border: 1px solid #cbd5e1; border-radius: 6px; font-family: inherit; }
        input[type="text"] { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 6px; margin-bottom: 10px; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body x-data="treeApp()" @open-editor.window="openModal($event.detail)" @toggle-node.window="toggleNode($event.detail.id)">

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <h2 style="margin-top:0;">🌳 Hierarchy Manager</h2>
        <div style="font-size: 0.8rem; color: #64748b;">Root is expanded by default.</div>
    </div>
    
    <ul>
        <template x-if="data">
            <div x-html="renderTree(data)"></div>
        </template>
    </ul>
</div>

<div x-show="showModal" class="modal-overlay" x-cloak>
    <div class="modal-content">
        <h3 x-text="modalAction === 'add' ? 'Add Child' : 'Edit Node'"></h3>
        <label style="font-size: 0.8rem; font-weight: bold;">Name</label>
        <input type="text" x-model="form.name" placeholder="Name">
        <label style="font-size: 0.8rem; font-weight: bold;">Value</label>
        <textarea x-model="form.value" placeholder="Value (Large text supported)"></textarea>
        <div style="display: flex; gap: 10px; justify-content: flex-end;">
            <button class="btn" style="background:#e2e8f0;" @click="showModal = false">Cancel</button>
            <button class="btn btn-edit" @click="saveNode()">Save</button>
        </div>
    </div>
</div>

<script>
function treeApp() {
    return {
        data: <?php echo json_encode($tree); ?>,
        showModal: false,
        modalAction: '',
        collapsed: {}, 
        form: { id: null, name: '', value: '' },

        // This runs automatically when Alpine starts
        init() {
            this.setInitialCollapse(this.data);
        },

        // Recursively set all nodes to collapsed: true, EXCEPT the Root (ID 1)
        setInitialCollapse(node) {
            if (node.id !== 1) {
                this.collapsed[node.id] = true;
            }
            if (node.children) {
                node.children.forEach(child => this.setInitialCollapse(child));
            }
        },

        toggleNode(id) {
            this.collapsed[id] = !this.collapsed[id];
        },

        renderTree(node) {
            const hasChildren = node.children && node.children.length > 0;
            const isCollapsed = this.collapsed[node.id];
            
            let childrenHtml = '';
            if (hasChildren) {
                const displayStyle = isCollapsed ? 'display:none;' : 'display:block;';
                childrenHtml = `<ul style="${displayStyle}">${node.children.map(child => this.renderTree(child)).join('')}</ul>`;
            }

            const arrow = hasChildren 
                ? `<button class="btn btn-toggle ${isCollapsed ? 'rotate-neg-90' : ''}" onclick="dispatchToggle(${node.id})">▼</button>` 
                : `<div style="width:30px"></div>`;

            const nameEsc = encodeURIComponent(node.name);
            const valueEsc = encodeURIComponent(node.value || '');

            return `
                <li>
                    <div class="node-card">
                        ${arrow}
                        <div class="node-content">
                            <span class="node-name">${node.name}</span>
                            <div class="node-value">${node.value || '<span style="color:#cbd5e1">...</span>'}</div>
                        </div>
                        <div style="display:flex; flex-direction:column; gap:5px;">
                            <button class="btn btn-add" onclick="dispatchOpenModal(this, 'add', ${node.id})">+ Child</button>
                            <button class="btn btn-edit" onclick="dispatchOpenModal(this, 'edit', ${node.id})" data-name="${nameEsc}" data-value="${valueEsc}">Edit</button>
                            ${node.id !== 1 ? `<button class="btn btn-del" onclick="window.deleteNode(${node.id})">Delete</button>` : ''}
                        </div>
                    </div>
                    ${childrenHtml}
                </li>
            `;
        },

        openModal(detail) {
            this.modalAction = detail.action;
            this.form.id = detail.id;
            this.form.name = detail.action === 'add' ? '' : decodeURIComponent(detail.name);
            this.form.value = detail.action === 'add' ? '' : decodeURIComponent(detail.value);
            this.showModal = true;
        },

        saveNode() {
            $.post('', { action: this.modalAction, node_id: this.form.id, name: this.form.name, value: this.form.value }, 
            () => location.reload());
        }
    }
}

function dispatchToggle(id) {
    window.dispatchEvent(new CustomEvent('toggle-node', { detail: { id } }));
}

function dispatchOpenModal(elem, action, id) {
	const name = elem.dataset.name || '';
	const value = elem.dataset.value || '';
    window.dispatchEvent(new CustomEvent('open-editor', { detail: { action, id, name, value } }));
}

window.deleteNode = function(id) {
    if (confirm('Delete node?')) $.post('', { action: 'delete', node_id: id }, () => location.reload());
};
</script>

</body>
</html>
