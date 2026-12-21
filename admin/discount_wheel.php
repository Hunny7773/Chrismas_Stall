<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
requireAdminLogin();
$errors = [];
$activeProducts = $pdo->query('SELECT id, name, unit, price FROM products WHERE is_active = 1 ORDER BY name')->fetchAll();
$products = array_values(array_unique(array_column($activeProducts, 'unit')));
if (!$products) $products = ['Plate'];
$wheel = $pdo->query('SELECT * FROM discount_wheel_settings WHERE id = 1')->fetch();
if (!$wheel) {
    $pdo->exec("INSERT INTO discount_wheel_settings (id, is_enabled, qualifying_unit, qualifying_quantity, minimum_order_amount) VALUES (1, 0, 'Plate', 2, 0)");
    $wheel = $pdo->query('SELECT * FROM discount_wheel_settings WHERE id = 1')->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['_csrf'] ?? null)) {
        flash('danger', 'Security token expired. Please retry.');
        header('Location: ' . APP_URL . '/admin/discount_wheel.php');
        exit;
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save-settings') {
        $unit = trim((string) ($_POST['qualifying_unit'] ?? ''));
        $quantity = filter_var($_POST['qualifying_quantity'] ?? null, FILTER_VALIDATE_INT);
        $minimumAmount = filter_var($_POST['minimum_order_amount'] ?? null, FILTER_VALIDATE_FLOAT);
        if (!in_array($unit, $products, true)) $errors[] = 'Choose a unit used by an active product.';
        if ($quantity === false || $quantity < 1 || $quantity > 999) $errors[] = 'Minimum qualifying quantity must be from 1 to 999.';
        if ($minimumAmount === false || $minimumAmount < 0 || $minimumAmount > 99999999) $errors[] = 'Minimum order amount must be zero or a positive amount.';
        if (!$errors) {
            $update = $pdo->prepare('UPDATE discount_wheel_settings SET is_enabled = ?, qualifying_unit = ?, qualifying_quantity = ?, minimum_order_amount = ? WHERE id = 1');
            $update->execute([isset($_POST['is_enabled']) ? 1 : 0, $unit, $quantity, number_format((float) $minimumAmount, 2, '.', '')]);
            flash('success', 'Wheel eligibility settings saved.');
            header('Location: ' . APP_URL . '/admin/discount_wheel.php');
            exit;
        }
    } elseif ($action === 'reorder-prizes') {
        $decodedIds = json_decode((string) ($_POST['prize_order'] ?? ''), true);
        if (!is_array($decodedIds) || count($decodedIds) === 0) {
            $errors[] = 'A valid wheel segment order is required.';
        } else {
            $ids = array_values(array_filter(array_map('intval', $decodedIds), static fn(int $id): bool => $id > 0));
            $ids = array_values(array_unique($ids));
            $knownIds = array_map('intval', array_column($pdo->query('SELECT id FROM discount_wheel_prizes')->fetchAll(), 'id'));
            sort($ids);
            sort($knownIds);
            if ($ids !== $knownIds) {
                $errors[] = 'The wheel segment list changed. Please refresh and try again.';
            } else {
                $update = $pdo->prepare('UPDATE discount_wheel_prizes SET display_order = ? WHERE id = ?');
                $pdo->beginTransaction();
                foreach (array_values(array_map('intval', $decodedIds)) as $position => $id) {
                    $update->execute([$position, $id]);
                }
                $pdo->commit();
                flash('success', 'Wheel segment order saved.');
                header('Location: ' . APP_URL . '/admin/discount_wheel.php');
                exit;
            }
        }
    } elseif (in_array($action, ['add-prize', 'edit-prize'], true)) {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $label = trim((string) ($_POST['label'] ?? ''));
        $rewardType = (string) ($_POST['reward_type'] ?? 'discount');
        $percent = filter_var($_POST['discount_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        $freeProductId = filter_var($_POST['free_product_id'] ?? null, FILTER_VALIDATE_INT);
        $freeProductQuantity = filter_var($_POST['free_product_quantity'] ?? 1, FILTER_VALIDATE_INT);
        $weight = filter_var($_POST['weight'] ?? 1, FILTER_VALIDATE_INT);
        $displayOrder = filter_var($_POST['display_order'] ?? 0, FILTER_VALIDATE_INT);
        $color = strtoupper(trim((string) ($_POST['color'] ?? '#2F855A')));
        if ($label === '' || mb_strlen($label) > 60) $errors[] = 'Prize label is required and must be 60 characters or fewer.';
        if (!in_array($rewardType, ['discount', 'free_product', 'none'], true)) $errors[] = 'Choose a valid reward type.';
        if ($rewardType === 'discount' && ($percent === false || $percent < 0 || $percent > 100)) $errors[] = 'Discount must be from 0% to 100%.';
        if ($rewardType === 'free_product' && (!in_array($freeProductId, array_column($activeProducts, 'id'), false) || $freeProductQuantity === false || $freeProductQuantity < 1 || $freeProductQuantity > 99)) $errors[] = 'Choose an active free item and a quantity from 1 to 99.';
        if ($weight === false || $weight < 1 || $weight > 1000) $errors[] = 'Prize chance weight must be from 1 to 1000.';
        if ($displayOrder === false || $displayOrder < 0 || $displayOrder > 9999) $errors[] = 'Display order must be from 0 to 9999.';
        if (!preg_match('/^#[0-9A-F]{6}$/', $color)) $errors[] = 'Choose a valid six-digit hex color.';
        if ($action === 'edit-prize' && !$id) $errors[] = 'Select a valid wheel prize to edit.';
        if (!$errors && $action === 'add-prize') {
            $insert = $pdo->prepare('INSERT INTO discount_wheel_prizes (label, reward_type, discount_percent, free_product_id, free_product_quantity, color, weight, display_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([$label, $rewardType, $rewardType === 'discount' ? number_format((float) $percent, 2, '.', '') : 0, $rewardType === 'free_product' ? $freeProductId : null, $rewardType === 'free_product' ? $freeProductQuantity : 1, $color, $weight, $displayOrder]);
            flash('success', 'Wheel segment added.');
            header('Location: ' . APP_URL . '/admin/discount_wheel.php');
            exit;
        }
        if (!$errors && $action === 'edit-prize') {
            $update = $pdo->prepare('UPDATE discount_wheel_prizes SET label = ?, reward_type = ?, discount_percent = ?, free_product_id = ?, free_product_quantity = ?, color = ?, weight = ?, display_order = ? WHERE id = ?');
            $update->execute([$label, $rewardType, $rewardType === 'discount' ? number_format((float) $percent, 2, '.', '') : 0, $rewardType === 'free_product' ? $freeProductId : null, $rewardType === 'free_product' ? $freeProductQuantity : 1, $color, $weight, $displayOrder, $id]);
            flash('success', 'Wheel segment updated.');
            header('Location: ' . APP_URL . '/admin/discount_wheel.php');
            exit;
        }
    } elseif (in_array($action, ['toggle-prize', 'delete-prize'], true)) {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id) {
            if ($action === 'toggle-prize') {
                $pdo->prepare('UPDATE discount_wheel_prizes SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
                flash('success', 'Wheel segment visibility updated.');
            } else {
                $pdo->prepare('DELETE FROM discount_wheel_prizes WHERE id = ?')->execute([$id]);
                flash('success', 'Wheel segment removed.');
            }
            header('Location: ' . APP_URL . '/admin/discount_wheel.php');
            exit;
        }
    }
}
$wheel = $pdo->query('SELECT * FROM discount_wheel_settings WHERE id = 1')->fetch();
$prizes = $pdo->query('SELECT * FROM discount_wheel_prizes ORDER BY display_order, id')->fetchAll();
$activePrizeCount = count(array_filter($prizes, static fn(array $prize): bool => (int) $prize['is_active'] === 1));
$pageTitle = 'Discount Wheel';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-intro-row wheel-admin-intro"><div><p class="eyebrow">A little surprise at checkout</p><h2>Spin &amp; save</h2><p class="text-secondary mb-0">Set who qualifies, choose the wheel rewards, and let the checkout do the rest.</p></div><span class="wheel-live-pill <?= $wheel['is_enabled'] && $activePrizeCount ? 'is-live' : '' ?>"><i></i><?= $wheel['is_enabled'] && $activePrizeCount ? 'Wheel is live' : 'Wheel is paused' ?></span></div>
<?php if ($errors): ?><div class="alert alert-danger"><strong>Could not save changes</strong><ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="wheel-admin-grid"><section class="admin-card wheel-rules-card"><div class="wheel-card-heading"><span class="wheel-rule-icon"><i class="bi bi-bullseye"></i></span><div><p class="eyebrow">Qualification</p><h3>Who gets a spin?</h3></div></div><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="save-settings"><label class="wheel-switch-row" for="wheelEnabled"><span><strong>Enable discount wheel</strong><small>Show the spin offer to eligible customers.</small></span><input id="wheelEnabled" type="checkbox" name="is_enabled" value="1" <?= $wheel['is_enabled'] ? 'checked' : '' ?>></label><div class="wheel-form-divider"></div><label class="form-label" for="qualifyingQuantity">Minimum qualifying quantity</label><div class="wheel-rule-fields"><input id="qualifyingQuantity" class="form-control" type="number" name="qualifying_quantity" min="1" max="999" value="<?= e($_POST['qualifying_quantity'] ?? $wheel['qualifying_quantity']) ?>" required><span>items measured by</span><select class="form-select" name="qualifying_unit"><?php foreach ($products as $unit): ?><option value="<?= e($unit) ?>" <?= (($_POST['qualifying_unit'] ?? $wheel['qualifying_unit']) === $unit) ? 'selected' : '' ?>><?= e($unit) ?></option><?php endforeach; ?></select></div><p class="wheel-field-hint">Example: set <strong>2</strong> and <strong>Plate</strong> to qualify when the order has any two plate items.</p><label class="form-label" for="minimumOrder">Minimum order total <span class="text-secondary fw-normal">· optional</span></label><div class="input-group wheel-minimum"><span class="input-group-text">₹</span><input id="minimumOrder" class="form-control" type="number" name="minimum_order_amount" min="0" step="0.01" value="<?= e($_POST['minimum_order_amount'] ?? $wheel['minimum_order_amount']) ?>" required></div><p class="wheel-field-hint">Leave at 0 to use quantity eligibility only.</p><button class="btn btn-pine" type="submit"><i class="bi bi-check2 me-1"></i>Save eligibility</button></form></section>
<section class="admin-card wheel-prizes-card"><div class="wheel-card-heading"><span class="wheel-prize-icon"><i class="bi bi-gift"></i></span><div><p class="eyebrow">Your rewards</p><h3>Wheel segments</h3></div><span class="wheel-prize-count"><?= $activePrizeCount ?> active</span></div><p class="wheel-description">Add as many slices as you like. Higher chance weights make a reward appear more often.</p><form method="post" class="wheel-add-prize"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="add-prize"><div class="wheel-add-main"><input class="form-control" name="label" maxlength="60" placeholder="Prize label · e.g. 5% off" required><div class="wheel-reward-type"><span class="form-label">Reward type</span><select class="form-select" name="reward_type" required><option value="discount">% off</option><option value="free_product">Free menu item</option><option value="none">No prize</option></select></div></div><div class="wheel-percent-fields"><label class="form-label" for="discountPercent">Discount percentage</label><div class="input-group"><input id="discountPercent" class="form-control" name="discount_percent" type="number" min="0" max="100" step="0.01" placeholder="% off" required><span class="input-group-text">%</span></div></div><div class="wheel-free-fields d-none"><label class="form-label" for="freeProductId">Free product</label><div class="input-group"><select id="freeProductId" class="form-select" name="free_product_id" aria-label="Free product"><option value="">Select a product</option><?php foreach ($activeProducts as $product): ?><option value="<?= e($product['id']) ?>"><?= e($product['name']) ?> — <?= e($product['unit']) ?></option><?php endforeach; ?></select><span class="input-group-text">×</span><input class="form-control" type="number" name="free_product_quantity" min="1" max="99" value="1" aria-label="Free product quantity"></div></div><div class="wheel-add-options"><label class="wheel-color-input" title="Segment color"><input type="color" name="color" value="#2F855A" aria-label="Segment color"></label><label class="wheel-weight-input"><span>Chance</span><input class="form-control" type="number" name="weight" min="1" max="1000" value="1" aria-label="Prize chance weight"></label><label class="wheel-weight-input"><span>Order</span><input class="form-control" type="number" name="display_order" min="0" max="9999" value="0" aria-label="Slice display order"></label><button class="btn btn-pine" type="submit"><i class="bi bi-plus-lg me-1"></i>Add slice</button></div><p class="wheel-field-hint">A <strong>0%</strong> slice can be “Better luck next time”. Chance is weighted against the other active slices.</p></form>
<div class="wheel-prize-list"><span class="wheel-drag-hint"><i class="bi bi-grip-horizontal"></i> Drag slices to change their position</span><?php if ($prizes): foreach ($prizes as $prize): ?><article class="wheel-prize-row <?= $prize['is_active'] ? '' : 'is-hidden' ?>" draggable="true" data-prize-id="<?= (int)$prize['id'] ?>"><button class="wheel-drag-handle" type="button" draggable="true" title="Drag to reorder" aria-label="Drag <?= e($prize['label']) ?>"><i class="bi bi-grip-vertical"></i></button><span class="wheel-prize-color" style="--slice-color: <?= e($prize['color']) ?>"></span><div class="wheel-prize-main"><strong><?= e($prize['label']) ?></strong><small><?php
if ($prize['reward_type'] === 'discount') {
    echo number_format((float)$prize['discount_percent'], 2) . '% discount · weight ' . (int)$prize['weight'];
} elseif ($prize['reward_type'] === 'free_product') {
    $freeProduct = array_filter($activeProducts, fn($p) => $p['id'] === (int)$prize['free_product_id']);
    echo 'Free ' . ($prize['free_product_quantity'] ?? 1) . ' × ' . ($freeProduct ? e(reset($freeProduct)['name']) : 'item');
} else {
    echo 'No prize';
}
?></small></div><?php if ($prize['reward_type'] === 'discount'): ?><span class="wheel-prize-discount"><?= number_format((float)$prize['discount_percent'], 2) ?>%</span><?php endif; ?><span class="wheel-position-actions"><button class="wheel-position-button" type="button" data-move-direction="-1" title="Move slice earlier" aria-label="Move <?= e($prize['label']) ?> earlier"><i class="bi bi-chevron-up"></i></button><button class="wheel-position-button" type="button" data-move-direction="1" title="Move slice later" aria-label="Move <?= e($prize['label']) ?> later"><i class="bi bi-chevron-down"></i></button></span><button class="icon-action" type="button" data-bs-toggle="modal" data-bs-target="#editPrize<?= (int)$prize['id'] ?>" aria-label="Edit <?= e($prize['label']) ?>"><i class="bi bi-pencil"></i></button><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="toggle-prize"><input type="hidden" name="id" value="<?= (int)$prize['id'] ?>"><button class="icon-action" type="submit" title="<?= $prize['is_active'] ? 'Pause' : 'Activate' ?> slice"><i class="bi bi-<?= $prize['is_active'] ? 'pause' : 'play' ?>-fill"></i></button></form><form method="post" data-confirm="Delete the <?= e($prize['label']) ?> wheel slice?"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="delete-prize"><input type="hidden" name="id" value="<?= (int)$prize['id'] ?>"><button class="icon-action action-cancel" type="submit" aria-label="Delete <?= e($prize['label']) ?>"><i class="bi bi-trash3"></i></button></form></article>
<div class="modal fade" id="editPrize<?= (int)$prize['id'] ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post"><div class="modal-header"><div><p class="eyebrow mb-1">Wheel reward</p><h2 class="modal-title">Edit slice</h2></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="edit-prize"><input type="hidden" name="id" value="<?= (int)$prize['id'] ?>"><label class="form-label">Prize label</label><input class="form-control mb-3" name="label" maxlength="60" value="<?= e($prize['label']) ?>" required><label class="form-label">Reward type</label><select class="form-select mb-3" name="reward_type" required><option value="discount" <?= $prize['reward_type'] === 'discount' ? 'selected' : '' ?>>% off</option><option value="free_product" <?= $prize['reward_type'] === 'free_product' ? 'selected' : '' ?>>Free menu item</option><option value="none" <?= $prize['reward_type'] === 'none' ? 'selected' : '' ?>>No prize</option></select><div class="wheel-percent-fields"><label class="form-label" for="editDiscountPercent<?= (int)$prize['id'] ?>">Discount percentage</label><div class="input-group"><input id="editDiscountPercent<?= (int)$prize['id'] ?>" class="form-control" name="discount_percent" type="number" min="0" max="100" step="0.01" value="<?= e($prize['discount_percent']) ?>" required><span class="input-group-text">%</span></div></div><div class="wheel-free-fields d-none"><label class="form-label" for="editFreeProductId<?= (int)$prize['id'] ?>">Free product</label><div class="input-group"><select id="editFreeProductId<?= (int)$prize['id'] ?>" class="form-select" name="free_product_id" aria-label="Free product"><option value="">Select a product</option><?php foreach ($activeProducts as $product): ?><option value="<?= e($product['id']) ?>" <?= $product['id'] == $prize['free_product_id'] ? 'selected' : '' ?>><?= e($product['name']) ?> — <?= e($product['unit']) ?></option><?php endforeach; ?></select><span class="input-group-text">×</span><input class="form-control" type="number" name="free_product_quantity" min="1" max="99" value="<?= (int)$prize['free_product_quantity'] ?>" aria-label="Free product quantity"></div></div><label class="form-label">Chance weight</label><input class="form-control mb-3" type="number" name="weight" min="1" max="1000" value="<?= (int)$prize['weight'] ?>" required><label class="form-label">Display order</label><input class="form-control mb-3" type="number" name="display_order" min="0" max="9999" value="<?= (int) $prize['display_order'] ?>" required><label class="form-label">Slice color</label><input class="form-control form-control-color d-block" type="color" name="color" value="<?= e($prize['color']) ?>" required></div><div class="modal-footer"><button class="btn btn-pine" type="submit">Save slice</button></div></form></div></div></div>
<?php endforeach; else: ?><div class="wheel-prize-empty"><i class="bi bi-pie-chart"></i><span>No slices yet. Add the first reward above.</span></div><?php endif; ?><form id="wheelReorderForm" method="post" class="d-none"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="reorder-prizes"><input type="hidden" id="wheelPrizeOrder" name="prize_order" value=""></form></div></section></div>
<aside class="wheel-tip-banner"><i class="bi bi-lightbulb"></i><span><strong>Friendly tip</strong> Start with a few small rewards, add a 0% “try again” slice if you want, and keep the eligibility rule simple.</span></aside>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const prizeList = document.querySelector('.wheel-prize-list');
    const reorderForm = document.getElementById('wheelReorderForm');
    const prizeOrderInput = document.getElementById('wheelPrizeOrder');
    let draggedRow = null;

    const savePrizeOrder = () => {
        if (!prizeList || !reorderForm || !prizeOrderInput) return;
        const ids = [...prizeList.querySelectorAll('.wheel-prize-row')].map(row => Number(row.dataset.prizeId));
        prizeOrderInput.value = JSON.stringify(ids);
        reorderForm.submit();
    };

    if (prizeList) {
        prizeList.querySelectorAll('.wheel-prize-row').forEach(row => {
            row.addEventListener('dragstart', event => {
                draggedRow = row;
                row.classList.add('is-dragging');
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', row.dataset.prizeId);
            });
            row.addEventListener('dragend', () => {
                row.classList.remove('is-dragging');
                prizeList.querySelectorAll('.wheel-prize-row').forEach(item => item.classList.remove('is-drag-over'));
                draggedRow = null;
            });
            row.addEventListener('dragover', event => {
                event.preventDefault();
            });
            row.addEventListener('dragenter', event => {
                event.preventDefault();
                if (draggedRow && draggedRow !== row) row.classList.add('is-drag-over');
            });
            row.addEventListener('dragleave', () => row.classList.remove('is-drag-over'));
            row.addEventListener('drop', event => {
                event.preventDefault();
                row.classList.remove('is-drag-over');
                if (!draggedRow || draggedRow === row) return;
                const rows = [...prizeList.querySelectorAll('.wheel-prize-row')];
                const targetIndex = rows.indexOf(row);
                const draggedIndex = rows.indexOf(draggedRow);
                if (draggedIndex < targetIndex) row.after(draggedRow);
                else row.before(draggedRow);
                savePrizeOrder();
            });

            row.querySelectorAll('[data-move-direction]').forEach(button => {
                button.addEventListener('click', () => {
                    const direction = Number(button.dataset.moveDirection);
                    const sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;
                    if (!sibling || !sibling.classList.contains('wheel-prize-row')) return;
                    if (direction < 0) sibling.before(row);
                    else sibling.after(row);
                    savePrizeOrder();
                });
            });
        });
    }

    const toggleRewardFields = (select) => {
        const value = select.value;
        const form = select.closest('form');
        const percentFields = form.querySelectorAll('.wheel-percent-fields');
        const freeFields = form.querySelectorAll('.wheel-free-fields');
        if (value === 'discount') {
            percentFields.forEach(el => el.classList.remove('d-none'));
            freeFields.forEach(el => el.classList.add('d-none'));
            percentFields.forEach(el => {
                el.querySelectorAll('input, select').forEach(input => {
                    input.required = true;
                    input.disabled = false;
                });
            });
            freeFields.forEach(el => {
                el.querySelectorAll('input, select').forEach(input => {
                    input.required = false;
                    input.disabled = true;
                });
            });
        } else if (value === 'free_product') {
            percentFields.forEach(el => el.classList.add('d-none'));
            freeFields.forEach(el => el.classList.remove('d-none'));
            percentFields.forEach(el => {
                el.querySelectorAll('input, select').forEach(input => {
                    input.required = false;
                    input.disabled = true;
                });
            });
            freeFields.forEach(el => {
                el.querySelectorAll('input, select').forEach(input => {
                    input.required = true;
                    input.disabled = false;
                });
            });
        } else {
            percentFields.forEach(el => el.classList.add('d-none'));
            freeFields.forEach(el => el.classList.add('d-none'));
            percentFields.forEach(el => {
                el.querySelectorAll('input, select').forEach(input => {
                    input.required = false;
                    input.disabled = true;
                });
            });
            freeFields.forEach(el => {
                el.querySelectorAll('input, select').forEach(input => {
                    input.required = false;
                    input.disabled = true;
                });
            });
        }
    };
    document.querySelectorAll('select[name="reward_type"]').forEach(select => {
        toggleRewardFields(select);
        select.addEventListener('change', () => toggleRewardFields(select));
    });
});
</script>
