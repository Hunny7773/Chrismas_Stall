<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
requireAdminLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['_csrf'] ?? null)) {
        flash('danger', 'Security token expired. Please retry.');
        header('Location: ' . APP_URL . '/admin/products.php');
        exit;
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id) {
            $stmt = $pdo->prepare('UPDATE products SET is_active = 1 - is_active WHERE id = ?');
            $stmt->execute([$id]);
            flash('success', 'Product visibility updated.');
        }
    } elseif (in_array($action, ['add', 'edit'], true)) {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['name'] ?? ''));
        $unit = trim((string) ($_POST['unit'] ?? ''));
        $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($name === '' || mb_strlen($name) > 120 || $unit === '' || mb_strlen($unit) > 30 || $price === false || $price <= 0 || $price > 99999999) {
            flash('danger', 'Enter a product name, valid positive price, and unit.');
        } elseif ($action === 'add') {
            $stmt = $pdo->prepare('INSERT INTO products (name, price, unit) VALUES (?, ?, ?)');
            $stmt->execute([$name, number_format((float) $price, 2, '.', ''), $unit]);
            flash('success', 'Product added to the menu.');
        } elseif ($id) {
            $stmt = $pdo->prepare('UPDATE products SET name = ?, price = ?, unit = ? WHERE id = ?');
            $stmt->execute([$name, number_format((float) $price, 2, '.', ''), $unit, $id]);
            flash('success', 'Product details updated.');
        }
    }
    header('Location: ' . APP_URL . '/admin/products.php');
    exit;
}

$products = $pdo->query('SELECT * FROM products ORDER BY is_active DESC, name')->fetchAll();
$pageTitle = 'Products';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-intro-row">
  <div><p class="eyebrow">Your stall menu</p><h2>Manage products</h2><p class="text-secondary mb-0">Prices and visibility apply to new orders. Past receipts remain unchanged.</p></div>
  <button class="btn btn-pine" data-bs-toggle="modal" data-bs-target="#addProduct"><i class="bi bi-plus-lg me-1"></i>Add product</button>
</div>
<div class="admin-card product-management"><div class="product-list-tools"><label class="product-search"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search products</span><input id="productSearch" type="search" placeholder="Search the menu" autocomplete="off"></label><span id="productCount" class="text-secondary small" aria-live="polite"></span></div><div class="table-responsive"><table class="table admin-table align-middle">
<thead><tr><th>Product</th><th>Price</th><th>Unit</th><th>Menu status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($products as $product): ?>
<tr data-product-row data-product-name="<?= e(mb_strtolower($product['name'] . ' ' . $product['unit'])) ?>">
  <td><span class="product-table-icon"><i class="bi bi-cup-hot"></i></span><strong><?= e($product['name']) ?></strong></td>
  <td class="money-cell">₹<?= number_format((float) $product['price'], 2) ?></td>
  <td><?= e($product['unit']) ?></td>
  <td><span class="badge-soft <?= $product['is_active'] ? 'badge-paid' : 'badge-cancelled' ?>"><?= $product['is_active'] ? 'Active' : 'Hidden' ?></span></td>
  <td><div class="table-actions">
    <button class="icon-action" type="button" data-bs-toggle="modal" data-bs-target="#edit-<?= (int) $product['id'] ?>" aria-label="Edit <?= e($product['name']) ?>"><i class="bi bi-pencil"></i></button>
    <form method="post"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><button class="icon-action" title="<?= $product['is_active'] ? 'Hide' : 'Activate' ?>" type="submit"><i class="bi bi-<?= $product['is_active'] ? 'eye-slash' : 'eye' ?>"></i></button></form>
  </div></td>
</tr>
<?php endforeach; if (!$products): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-basket"></i><strong>No products yet</strong><span>Add your first menu item to get started.</span></div></td></tr><?php endif; ?>
</tbody></table></div></div>
<?php foreach ($products as $product): ?>
<div class="modal fade" id="edit-<?= (int) $product['id'] ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post">
  <div class="modal-header"><div><p class="eyebrow mb-1">Menu item</p><h2 class="modal-title">Edit product</h2></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><label class="form-label">Product name</label><input class="form-control mb-3" name="name" maxlength="120" value="<?= e($product['name']) ?>" required><div class="row"><div class="col-6"><label class="form-label">Price (₹)</label><input class="form-control" name="price" type="number" step="0.01" min="0.01" value="<?= e($product['price']) ?>" required></div><div class="col-6"><label class="form-label">Unit</label><input class="form-control" name="unit" maxlength="30" value="<?= e($product['unit']) ?>" required></div></div></div>
  <div class="modal-footer"><button class="btn btn-pine" type="submit">Save changes</button></div>
</form></div></div></div>
<?php endforeach; ?>
<div class="modal fade" id="addProduct" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post">
  <div class="modal-header"><div><p class="eyebrow mb-1">New menu item</p><h2 class="modal-title">Add product</h2></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="add"><label class="form-label">Product name</label><input class="form-control mb-3" name="name" maxlength="120" placeholder="e.g. Masala Chai" required><div class="row"><div class="col-6"><label class="form-label">Price (₹)</label><input class="form-control" name="price" type="number" min="0.01" step="0.01" placeholder="0.00" required></div><div class="col-6"><label class="form-label">Unit</label><input class="form-control" name="unit" maxlength="30" placeholder="Cup, Plate, Piece" required></div></div></div>
  <div class="modal-footer"><button class="btn btn-pine" type="submit">Add to menu</button></div>
</form></div></div></div>
<script>
(() => {
  const input = document.getElementById('productSearch');
  const rows = [...document.querySelectorAll('[data-product-row]')];
  const count = document.getElementById('productCount');
  const filter = () => {
    const query = input.value.trim().toLocaleLowerCase();
    let visible = 0;
    rows.forEach(row => {
      const matches = row.dataset.productName.includes(query);
      row.hidden = !matches;
      if (matches) visible += 1;
    });
    count.textContent = `${visible} of ${rows.length} products`;
  };
  input.addEventListener('input', filter);
  filter();
})();
</script>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
