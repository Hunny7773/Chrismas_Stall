(() => {
  const root = document.querySelector('[data-pos]');
  if (!root) return;
  const products = JSON.parse(root.dataset.products || '[]');
  const wheelConfig = JSON.parse(root.dataset.wheelConfig || '{}');
  const wheelPrizes = JSON.parse(root.dataset.wheelPrizes || '[]');
  const quantities = new Map();
  let discountReward = null;
  let pendingReward = null;
  let wheelUsed = false;
  let spinning = false;
  let busy = false;
  const money = value => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(value);
  const esc = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
  const total = () => products.reduce((sum, product) => sum + Number(product.price) * (quantities.get(Number(product.id)) || 0), 0);
  const count = () => [...quantities.values()].reduce((sum, quantity) => sum + quantity, 0);
  const discountValue = () => {
    if (discountReward?.reward_type === 'free_product') {
      const freeProduct = products.find(product => Number(product.id) === Number(discountReward.free_product_id));
      return freeProduct ? Math.round(Number(freeProduct.price) * 100) * Number(discountReward.free_product_quantity || 1) / 100 : 0;
    }
    return Math.round(total() * 100 * Number(discountReward?.discount_percent || 0) / 100) / 100;
  };
  const payable = () => Math.max(0, total() - discountValue());
  const requestTokenInput = document.getElementById('requestToken');
  const newRequestToken = () => Array.from(crypto.getRandomValues(new Uint8Array(32)), byte => byte.toString(16).padStart(2, '0')).join('');
  const posStateKey = 'christmas-pos-basket-v1';
  const savePosState = () => {
    try {
      sessionStorage.setItem(posStateKey, JSON.stringify({
        requestToken: requestTokenInput.value,
        customerName: document.getElementById('customerName').value,
        basket: [...quantities.entries()].map(([product_id, quantity]) => ({ product_id, quantity }))
      }));
    } catch (_) {}
  };
  const loadPosState = () => {
    try { return JSON.parse(sessionStorage.getItem(posStateKey) || 'null'); } catch (_) { return null; }
  };

  function toast(message) {
    const node = document.getElementById('posToast');
    node.textContent = message;
    node.classList.add('show');
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => node.classList.remove('show'), 2200);
  }
  function render() {
    const grid = document.getElementById('productGrid');
    const search = (document.getElementById('menuSearch')?.value || '').trim().toLocaleLowerCase();
    const visibleProducts = products.filter(product => String(product.name).toLocaleLowerCase().includes(search) || String(product.unit).toLocaleLowerCase().includes(search));
    const itemCount = document.getElementById('menuItemCount');
    if (itemCount) itemCount.textContent = `${visibleProducts.length} ${visibleProducts.length === 1 ? 'item' : 'items'}`;
    grid.innerHTML = visibleProducts.length ? visibleProducts.map(product => {
      const quantity = quantities.get(Number(product.id)) || 0;
      return `<article class="product-card ${quantity ? 'is-selected' : ''}" data-card="${Number(product.id)}">
        <button type="button" class="product-main" data-add="${Number(product.id)}" aria-label="Add ${esc(product.name)}">
          <span class="product-art" aria-hidden="true"><i class="bi bi-egg-fried"></i></span><span class="product-copy"><span class="product-name">${esc(product.name)}</span>
          <span class="product-meta">Per ${esc(String(product.unit).toLocaleLowerCase())}</span></span><span class="product-price-block"><strong class="product-price">${money(product.price)}</strong><small>each</small></span>
        </button>
        <div class="quantity-control"><button type="button" class="qty-button" data-minus="${Number(product.id)}" aria-label="Remove one ${esc(product.name)}">−</button><span class="qty-value">${quantity}</span><button type="button" class="qty-button qty-plus" data-add="${Number(product.id)}" aria-label="Add one ${esc(product.name)}">+</button></div>
      </article>`;
    }).join('') : (products.length ? '<div class="empty-menu"><i class="bi bi-search"></i><h3>No items found</h3><p>Try a different name or unit.</p></div>' : '<div class="empty-menu"><i class="bi bi-basket"></i><h3>Menu is being prepared</h3><p>There are no active products. Ask the administrator to update the menu.</p></div>');
    const activeLines = products.filter(product => quantities.get(Number(product.id)) > 0);
    const purchasedSummary = activeLines.map(product => {
      const quantity = quantities.get(Number(product.id));
      return `<div class="summary-line"><div><strong>${esc(product.name)}</strong><small>${quantity} × ${money(product.price)}</small></div><strong>${money(Number(product.price) * quantity)}</strong><button type="button" class="summary-remove" data-minus="${Number(product.id)}" aria-label="Remove one ${esc(product.name)}"><i class="bi bi-dash"></i></button></div>`;
    }).join('');
    const freeProduct = discountReward?.reward_type === 'free_product' ? products.find(product => Number(product.id) === Number(discountReward.free_product_id)) : null;
    const freeSummary = freeProduct ? `<div class="summary-line free-item-line"><div><strong><i class="bi bi-gift-fill"></i> ${esc(freeProduct.name)}</strong><small>${Number(discountReward.free_product_quantity)} × ${money(freeProduct.price)} · complimentary</small></div><strong>FREE</strong></div>` : '';
    document.getElementById('summaryLines').innerHTML = purchasedSummary + freeSummary;
    document.getElementById('orderEmpty').classList.toggle('d-none', activeLines.length > 0);
    const clearBtn = document.getElementById('clearBasket');
    if (clearBtn) clearBtn.hidden = count() === 0 || busy;
    document.querySelectorAll('[data-total]').forEach(node => node.textContent = money(payable()));
    document.querySelectorAll('[data-count]').forEach(node => node.textContent = String(count()));
    document.querySelectorAll('[data-checkout]').forEach(button => button.disabled = count() === 0 || busy);
    updateWheelOffer();
    const discountVisible = Boolean(discountReward && discountValue() > 0);
    document.getElementById('discountApplied').hidden = !discountReward;
    document.getElementById('discountAppliedLabel').textContent = discountReward ? (discountVisible ? `${discountReward.label} applied` : 'Spin used · no discount this time') : '';
    document.getElementById('discountBreakdown').hidden = !discountVisible;
    document.getElementById('subtotalAmount').textContent = money(total());
    document.getElementById('discountAmount').textContent = `−${money(discountValue())}`;
    document.getElementById('discountBreakdownLabel').textContent = discountReward?.label || 'Reward discount';
    document.querySelector('.order-total').classList.toggle('has-discount', discountVisible);
    savePosState();
  }
  function basketHashChanged() {
    if (discountReward || pendingReward || wheelUsed) {
      discountReward = null;
      pendingReward = null;
      wheelUsed = false;
      requestTokenInput.value = newRequestToken();
      const disc = document.getElementById('wheelDisc');
      disc.style.transition = 'none';
      disc.style.transform = 'rotate(0deg)';
      requestAnimationFrame(() => { disc.style.transition = ''; });
    }
  }
  let eligibilityPopupShown = false;
  const qualifyingQtyCount = () => products.reduce((sum, product) => (
    String(product.unit).trim().toLowerCase() === String(wheelConfig.qualifying_unit || '').trim().toLowerCase()
      ? sum + (quantities.get(Number(product.id)) || 0)
      : sum
  ), 0);
  const firstQualifyingProduct = () => products.find(product =>
    String(product.unit).trim().toLowerCase() === String(wheelConfig.qualifying_unit || '').trim().toLowerCase()
  );

  function change(id, amount) {
    const prevQualifying = qualifyingQtyCount();
    const previous = quantities.get(id) || 0;
    const next = Math.max(0, Math.min(999, previous + amount));
    if (next !== previous) basketHashChanged();
    if (next) quantities.set(id, next); else quantities.delete(id);
    render();

    const nextQualifying = qualifyingQtyCount();
    const requiredQty = Number(wheelConfig.qualifying_quantity || 2);
    if (wheelConfig.is_enabled && wheelPrizes.length && !eligibilityPopupShown && !discountReward && prevQualifying < requiredQty && nextQualifying >= requiredQty && wheelEligible()) {
      eligibilityPopupShown = true;
      setTimeout(() => bootstrap.Modal.getOrCreateInstance(document.getElementById('wheelEligibleModal')).show(), 120);
    }
    if (nextQualifying < requiredQty) eligibilityPopupShown = false;
  }

  function wheelEligible() {
    if (!wheelConfig.is_enabled || !wheelPrizes.length || count() < 1) return false;
    const qualifying = products.reduce((sum, product) => String(product.unit).trim().toLowerCase() === String(wheelConfig.qualifying_unit).trim().toLowerCase() ? sum + (quantities.get(Number(product.id)) || 0) : sum, 0);
    return qualifying >= Number(wheelConfig.qualifying_quantity || 1) && Math.round(total() * 100) >= Math.round(Number(wheelConfig.minimum_order_amount || 0) * 100);
  }
  function updateWheelOffer() {
    const offer = document.getElementById('discountWheelOffer');
    if (!offer) return;
    if (!wheelConfig.is_enabled || !wheelPrizes.length || discountReward) { offer.hidden = true; return; }
    offer.hidden = false;
    const qualifying = qualifyingQtyCount();
    const requiredQty = Math.max(1, Number(wheelConfig.qualifying_quantity || 1));
    const needed = Math.max(0, requiredQty - qualifying);
    const minAmount = Number(wheelConfig.minimum_order_amount || 0);
    const amountRemaining = Math.max(0, Math.round((minAmount - total()) * 100) / 100);
    const progressPct = Math.min(100, Math.round((qualifying / requiredQty) * 100));
    const progressFill = document.getElementById('wheelProgressFill');
    if (progressFill) progressFill.style.width = `${progressPct}%`;
    offer.classList.toggle('is-ready', wheelEligible() && !wheelUsed);
    let message = 'Your order qualifies for a spin!';
    if (pendingReward) message = `You won ${pendingReward.label}. Tap to apply your reward.`;
    else if (needed > 0) message = `Add ${needed} more ${wheelConfig.qualifying_unit} item${needed === 1 ? '' : 's'} to unlock your spin.`;
    else if (amountRemaining > 0) message = `Add ${money(amountRemaining)} more to unlock your spin.`;
    else if (wheelUsed) message = 'Your spin has been used for this order.';
    document.getElementById('wheelEligibilityText').textContent = message;
    const button = document.getElementById('openWheel');
    const hasName = Boolean(document.getElementById('customerName').value.trim());
    button.disabled = !wheelEligible() || (wheelUsed && !pendingReward);
    button.title = !hasName && wheelEligible() ? 'Enter the customer name first' : '';
    button.innerHTML = pendingReward ? 'View reward <i class="bi bi-arrow-up-right"></i>' : (wheelUsed ? 'Used <i class="bi bi-check2"></i>' : 'Spin <i class="bi bi-arrow-up-right"></i>');
  }
  function drawWheel(prizes) {
    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', '0 0 320 320');
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', prizes.map(prize => prize.label).join(', '));
    const cx = 160, cy = 160, radius = 154;
    const slice = 360 / prizes.length;
    prizes.forEach((prize, index) => {
      const start = (-90 + index * slice) * Math.PI / 180;
      const end = (-90 + (index + 1) * slice) * Math.PI / 180;
      const x1 = cx + radius * Math.cos(start), y1 = cy + radius * Math.sin(start);
      const x2 = cx + radius * Math.cos(end), y2 = cy + radius * Math.sin(end);
      const path = document.createElementNS(svgNS, 'path');
      if (prizes.length === 1) path.setAttribute('d', `M ${cx} ${cy} L ${cx} ${cy-radius} A ${radius} ${radius} 0 1 1 ${cx} ${cy+radius} A ${radius} ${radius} 0 1 1 ${cx} ${cy-radius} Z`);
      else path.setAttribute('d', `M ${cx} ${cy} L ${x1} ${y1} A ${radius} ${radius} 0 ${slice > 180 ? 1 : 0} 1 ${x2} ${y2} Z`);
      path.setAttribute('fill', /^#[\da-f]{6}$/i.test(prize.color) ? prize.color : '#387853');
      path.setAttribute('stroke', '#fff');
      path.setAttribute('stroke-width', '2');
      svg.appendChild(path);
      const mid = -90 + (index + .5) * slice;
      const labelRadius = radius * .67;
      const lx = cx + labelRadius * Math.cos(mid * Math.PI / 180);
      const ly = cy + labelRadius * Math.sin(mid * Math.PI / 180);
      const text = document.createElementNS(svgNS, 'text');
      text.setAttribute('class', 'wheel-segment-label');
      text.setAttribute('x', lx);
      text.setAttribute('y', ly);
      const label = String(prize.label);
      const words = label.split(/\s+/);
      const lines = [];
      words.forEach(word => {
        const last = lines.length - 1;
        if (last >= 0 && `${lines[last]} ${word}`.length <= 10) lines[last] += ` ${word}`;
        else lines.push(word);
      });
      if (lines.length > 2) lines.splice(2, lines.length - 2, `${lines[1].slice(0, 7)}…`);
      lines.forEach((line, lineIndex) => {
        const tspan = document.createElementNS(svgNS, 'tspan');
        tspan.setAttribute('x', lx);
        tspan.setAttribute('dy', lineIndex === 0 ? (lines.length > 1 ? '-.55em' : '.35em') : '1.1em');
        tspan.textContent = line;
        text.appendChild(tspan);
      });
      svg.appendChild(text);
    });
    const disc = document.getElementById('wheelDisc');
    disc.innerHTML = '';
    disc.appendChild(svg);
  }
  function celebrateWheel() {
    const stage = document.querySelector('.wheel-stage');
    stage.querySelectorAll('.wheel-confetti-piece').forEach(piece => piece.remove());
    const colors = ['#d7ad49', '#2d8056', '#d86460', '#5785a1', '#f4d781', '#7da66c'];
    for (let index = 0; index < 30; index++) {
      const piece = document.createElement('span');
      piece.className = 'wheel-confetti-piece';
      piece.style.setProperty('--confetti-x', `${Math.round(Math.random() * 180 - 90)}px`);
      piece.style.setProperty('--confetti-y', `${Math.round(Math.random() * 130 + 45)}px`);
      piece.style.setProperty('--confetti-rotate', `${Math.round(Math.random() * 620 - 310)}deg`);
      piece.style.setProperty('--confetti-delay', `${Math.random() * 220}ms`);
      piece.style.setProperty('--confetti-color', colors[index % colors.length]);
      stage.appendChild(piece);
      setTimeout(() => piece.remove(), 1500);
    }
  }
  drawWheel(wheelPrizes);
  const wheelModalElement = document.getElementById('discountWheelModal');
  const wheelModal = bootstrap.Modal.getOrCreateInstance(wheelModalElement);
  const spinButton = document.getElementById('spinWheelButton');
  const wheelHubButton = document.getElementById('wheelHubButton');
  wheelHubButton.addEventListener('click', () => spinButton.click());
  wheelModalElement.addEventListener('hide.bs.modal', event => { if (spinning) event.preventDefault(); });
  const openWheelButton = document.getElementById('openWheel');
  if (openWheelButton) openWheelButton.addEventListener('click', () => {
    const customerName = document.getElementById('customerName').value.trim();
    if (!customerName && !pendingReward) {
      document.getElementById('customerName').focus();
      toast('Enter the customer name before spinning.');
      return;
    }
    wheelModal.show();
  });
  document.getElementById('menuSearch')?.addEventListener('input', render);
  const clearBasketButton = document.getElementById('clearBasket');
  if (clearBasketButton) clearBasketButton.addEventListener('click', () => {
    quantities.clear();
    basketHashChanged();
    render();
    toast('Order cleared.');
  });
  spinButton.addEventListener('click', async () => {
    if (pendingReward) {
      discountReward = pendingReward;
      pendingReward = null;
      wheelUsed = true;
      render();
      wheelModal.hide();
      return;
    }
    if (spinning || !wheelEligible()) return;
    const customerName = document.getElementById('customerName').value.trim();
    if (!customerName) { document.getElementById('customerName').focus(); toast('Enter the customer name before spinning.'); return; }
    spinning = true;
    spinButton.disabled = true;
    wheelHubButton.disabled = true;
    spinButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Finding your reward…';
    const result = document.getElementById('wheelResult');
    result.classList.remove('is-winner');
    result.textContent = 'Here comes your surprise…';
    try {
      const response = await fetch(`${root.dataset.base}/api/spin_discount.php`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ csrf: root.dataset.csrf, request_token: requestTokenInput.value, customer_name: customerName, items: [...quantities.entries()].map(([product_id, quantity]) => ({ product_id, quantity })) }) });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'The wheel could not spin.');
      drawWheel(data.prizes);
      const disc = document.getElementById('wheelDisc');
      const target = (360 - ((data.winner_index + .5) * (360 / data.prizes.length)) % 360) % 360;
      disc.style.transform = `rotate(${360 * 8 + target}deg)`;
      const reward = { token: data.discount_token, label: data.prize.label, reward_type: data.prize.reward_type, discount_percent: Number(data.prize.discount_percent), free_product_id: Number(data.prize.free_product_id || 0), free_product_quantity: Number(data.prize.free_product_quantity || 0), free_product_name: data.prize.free_product_name || '', free_product_unit: data.prize.free_product_unit || '' };
      wheelUsed = true;
      await new Promise(resolve => setTimeout(resolve, 4750));
      pendingReward = reward;
      updateWheelOffer();
      const wonDiscount = data.prize.reward_type === 'discount' && Number(data.prize.discount_percent) > 0;
      result.textContent = wonDiscount ? `You got ${data.prize.label}!` : (data.prize.reward_type === 'free_product' ? `You won ${data.prize.label}!` : data.prize.label);
      result.classList.add('is-winner');
      if (wonDiscount || data.prize.reward_type === 'free_product') celebrateWheel();
      spinButton.innerHTML = wonDiscount ? `Apply ${Number(data.prize.discount_percent)}% discount` : (data.prize.reward_type === 'free_product' ? 'Add free item to order' : 'Continue to checkout');
      spinButton.disabled = false;
      wheelHubButton.disabled = false;
      const canApplyReward = wonDiscount || data.prize.reward_type === 'free_product';
      wheelHubButton.innerHTML = canApplyReward ? '<i class="bi bi-check2" aria-hidden="true"></i><small>APPLY</small>' : '<i class="bi bi-arrow-right" aria-hidden="true"></i><small>DONE</small>';
      wheelHubButton.setAttribute('aria-label', canApplyReward ? 'Apply the reward to this order' : 'Continue to checkout');
    } catch (error) {
      requestTokenInput.value = newRequestToken();
      wheelUsed = false;
      result.textContent = error.message || 'Please try spinning again.';
      spinButton.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Try again';
      spinButton.disabled = false;
      wheelHubButton.disabled = false;
      updateWheelOffer();
    } finally { spinning = false; }
  });
  document.getElementById('removeDiscount').addEventListener('click', () => { discountReward = null; wheelUsed = true; render(); });
  document.getElementById('customerName').addEventListener('input', () => {
    if (discountReward || pendingReward) basketHashChanged();
    updateWheelOffer();
    savePosState();
  });
  document.getElementById('eligibleSpinNow').addEventListener('click', () => {
    const customerName = document.getElementById('customerName').value.trim();
    if (!customerName) {
      bootstrap.Modal.getOrCreateInstance(document.getElementById('wheelEligibleModal')).hide();
      document.getElementById('customerName').focus();
      toast('Enter the customer name before spinning.');
      return;
    }
    const basket = [...quantities.entries()].map(([product_id, quantity]) => ({ product_id, quantity }));
    const params = new URLSearchParams({
      request_token: requestTokenInput.value,
      customer_name: customerName,
      basket: JSON.stringify(basket)
    });
    window.location.href = `${root.dataset.base}/spin-wheel.php?${params.toString()}`;
  });
  root.addEventListener('click', event => {
    const add = event.target.closest('[data-add]');
    const minus = event.target.closest('[data-minus]');
    if (add) change(Number(add.dataset.add), 1);
    else if (minus) change(Number(minus.dataset.minus), -1);
  });
  const modalElement = document.getElementById('upiModal');
  const upiModal = bootstrap.Modal.getOrCreateInstance(modalElement);
  modalElement.addEventListener('shown.bs.modal', () => {
    document.querySelectorAll('[data-upi-save]').forEach(button => {
      button.disabled = false;
      if (button.dataset.originalHtml) {
        button.innerHTML = button.dataset.originalHtml;
        delete button.dataset.originalHtml;
      }
    });
  });
  document.querySelectorAll('[data-checkout="upi"]').forEach(button => button.addEventListener('click', () => {
    const customerName = document.getElementById('customerName').value.trim();
    if (!customerName) {
      document.getElementById('customerName').focus();
      toast('Enter the customer name to continue.');
      return;
    }
    if (count() < 1) {
      toast('Add at least one item to the order.');
      return;
    }
    document.getElementById('upiAmount').textContent = money(payable());
    upiModal.show();
  }));
  document.getElementById('copyUpiAmount').addEventListener('click', async event => {
    const amount = payable().toFixed(2);
    try {
      await navigator.clipboard.writeText(amount);
      const label = event.currentTarget.querySelector('span');
      label.textContent = 'Copied';
      setTimeout(() => { label.textContent = 'Copy'; }, 1800);
    } catch (_) {
      toast(`Amount: ₹${amount}`);
    }
  });
  const paidUpiButton = document.querySelector('[data-upi-save="Paid"]');
  const pendingUpiButton = document.querySelector('[data-upi-save="Pending"]');
  paidUpiButton.addEventListener('click', event => {
    event.preventDefault();
    if (!busy) submitOrder('UPI', 'Paid');
  });
  pendingUpiButton.addEventListener('click', event => {
    event.preventDefault();
    if (!busy) submitOrder('UPI', 'Pending');
  });

  async function submitOrder(method, status) {
    if (busy || count() < 1) return;
    const customerName = document.getElementById('customerName').value.trim();
    if (!customerName) {
      document.getElementById('customerName').focus();
      toast('Enter the customer name to continue.');
      return;
    }
    busy = true;
    const buttons = [...document.querySelectorAll('[data-checkout], [data-upi-save]')];
    buttons.forEach(button => { button.disabled = true; button.dataset.originalHtml ||= button.innerHTML; button.textContent = 'Saving…'; });
    const payload = {
      csrf: root.dataset.csrf,
      request_token: document.getElementById('requestToken').value,
      payment_method: method,
      payment_status: status,
      customer_name: customerName,
      discount_token: discountReward?.token || '',
      items: [...quantities.entries()].map(([product_id, quantity]) => ({ product_id, quantity }))
    };
    try {
      const response = await fetch(`${root.dataset.base}/api/create_order.php`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(payload) });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'Unable to save the order.');
      upiModal.hide();
      showConfirmation(data);
    } catch (error) {
      toast(error.message || 'Network error. Please try again.');
    } finally {
      busy = false;
      buttons.forEach(button => { button.innerHTML = button.dataset.originalHtml || button.innerHTML; delete button.dataset.originalHtml; });
      render();
    }
  }
  function showConfirmation(data) {
    const order = data.order;
    const rows = data.items.map(item => `<div class="receipt-line ${item.is_free ? 'receipt-free-line' : ''}"><span>${Number(item.quantity)} × ${esc(item.product_name)}${item.is_free ? '<small>Complimentary wheel reward</small>' : `<small>${money(item.unit_price)} each</small>`}</span><strong>${item.is_free ? 'FREE' : money(item.subtotal)}</strong></div>`).join('');
    const discountLine = Number(order.discount_amount) > 0 ? `<div class="receipt-line receipt-discount"><span>${esc(order.discount_label || `${order.discount_percent}% discount`)}</span><strong>−${money(order.discount_amount)}</strong></div>` : '';
    document.getElementById('confirmationContent').innerHTML = `<div class="success-mark"><i class="bi bi-check-lg"></i></div><p class="eyebrow">Order saved</p><h2 class="order-number">${esc(order.order_number)}</h2><p class="text-secondary">${esc(order.customer_name)}</p><div class="receipt-lines">${rows}${discountLine}</div><div class="receipt-total"><span>Total paid</span><strong>${money(order.total_amount)}</strong></div><div class="receipt-badges"><span class="badge-soft badge-upi">${esc(order.payment_method)}</span><span class="badge-soft ${order.payment_status === 'Paid' ? 'badge-paid' : 'badge-pending'}">${esc(order.payment_status)}</span></div>`;
    document.getElementById('posWorkspace').classList.add('d-none');
    document.getElementById('confirmationScreen').classList.remove('d-none');
    try { sessionStorage.removeItem(posStateKey); } catch (_) {}
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  document.getElementById('nextOrder').addEventListener('click', async () => {
    quantities.clear();
    document.getElementById('customerName').value = '';
    discountReward = null;
    pendingReward = null;
    wheelUsed = false;
    // Generate a fresh 256-bit request token for the next order.
    requestTokenInput.value = newRequestToken();
    document.getElementById('confirmationScreen').classList.add('d-none');
    document.getElementById('posWorkspace').classList.remove('d-none');
    render();
  });
  const savedPosState = loadPosState();
  if (savedPosState && !root.dataset.wheelBasket) {
    (savedPosState.basket || []).forEach(item => quantities.set(Number(item.product_id), Number(item.quantity)));
    if (savedPosState.customerName) document.getElementById('customerName').value = savedPosState.customerName;
    if (/^[a-f0-9]{64}$/.test(savedPosState.requestToken || '')) requestTokenInput.value = savedPosState.requestToken;
  }
  const wheelBasket = (() => { try { return JSON.parse(root.dataset.wheelBasket || '[]'); } catch (_) { return []; } })();
  if (wheelBasket.length) {
    wheelBasket.forEach(item => quantities.set(Number(item.product_id), Number(item.quantity)));
  }
  if (root.dataset.wheelCustomer) {
    document.getElementById('customerName').value = root.dataset.wheelCustomer;
  }
  if (root.dataset.wheelToken) {
    requestTokenInput.value = root.dataset.wheelToken;
  }
  try {
    const wheelReward = JSON.parse(root.dataset.wheelReward || 'null');
    if (wheelReward) {
      discountReward = {
        token: wheelReward.token || '',
        label: wheelReward.label || 'Wheel reward',
        reward_type: wheelReward.reward_type || 'none',
        discount_percent: Number(wheelReward.discount_percent || 0),
        free_product_id: Number(wheelReward.free_product_id || 0),
        free_product_quantity: Number(wheelReward.free_product_quantity || 0)
      };
      wheelUsed = true;
      eligibilityPopupShown = true;
    }
  } catch (_) {}
  render();

  const requiredQualifyingQty = Number(wheelConfig.qualifying_quantity || 2);
  if (wheelConfig.is_enabled && wheelPrizes.length && qualifyingQtyCount() >= requiredQualifyingQty && !eligibilityPopupShown && !discountReward && wheelEligible()) {
    eligibilityPopupShown = true;
    setTimeout(() => bootstrap.Modal.getOrCreateInstance(document.getElementById('wheelEligibleModal')).show(), 180);
  }

  const eligibleQuantity = document.getElementById('eligibleQuantity');
  const eligibleMinus = document.getElementById('eligibleMinus');
  const eligiblePlus = document.getElementById('eligiblePlus');
  const refreshEligibleQuantity = () => {
    const quantity = qualifyingQtyCount();
    eligibleQuantity.textContent = String(quantity);
    eligibleMinus.disabled = quantity <= requiredQualifyingQty;
  };
  eligibleMinus.addEventListener('click', () => {
    const targetProduct = firstQualifyingProduct();
    if (targetProduct && qualifyingQtyCount() > requiredQualifyingQty) {
      change(Number(targetProduct.id), -1);
      refreshEligibleQuantity();
    }
  });
  eligiblePlus.addEventListener('click', () => {
    const targetProduct = firstQualifyingProduct();
    if (targetProduct) {
      change(Number(targetProduct.id), 1);
      refreshEligibleQuantity();
    }
  });
  document.getElementById('wheelEligibleModal').addEventListener('shown.bs.modal', refreshEligibleQuantity);
})();
