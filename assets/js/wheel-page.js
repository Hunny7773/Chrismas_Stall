(() => {
  const root = document.querySelector('[data-wheel-page]');
  if (!root) return;
  const prizes = JSON.parse(root.dataset.prizes || '[]');
  const basket = JSON.parse(root.dataset.basket || '[]');
  const button = document.getElementById('standaloneSpinButton');
  const hubButton = document.getElementById('wheelHubButton');
  const setSpinDisabled = disabled => { button.disabled = disabled; hubButton.disabled = disabled; };
  const status = document.getElementById('spinStatus');
  const prizeModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('spinPrizeModal'));
  let spinning = false;

  function drawWheel(items) {
    const disc = document.getElementById('standaloneWheel');
    disc.innerHTML = '';
    if (!items.length) {
      disc.innerHTML = '<div class="spin-empty-wheel">No rewards available</div>';
      setSpinDisabled(true);
      return;
    }
    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', '0 0 360 360');
    const cx = 180, cy = 180, radius = 172;
    const slice = 360 / items.length;
    items.forEach((prize, index) => {
      const start = (-90 + index * slice) * Math.PI / 180;
      const end = (-90 + (index + 1) * slice) * Math.PI / 180;
      const x1 = cx + radius * Math.cos(start), y1 = cy + radius * Math.sin(start);
      const x2 = cx + radius * Math.cos(end), y2 = cy + radius * Math.sin(end);
      const path = document.createElementNS(svgNS, 'path');
      path.setAttribute('d', `M ${cx} ${cy} L ${x1} ${y1} A ${radius} ${radius} 0 ${slice > 180 ? 1 : 0} 1 ${x2} ${y2} Z`);
      path.setAttribute('fill', /^#[\da-f]{6}$/i.test(prize.color) ? prize.color : '#387853');
      path.setAttribute('stroke', '#fff');
      path.setAttribute('stroke-width', '3');
      svg.appendChild(path);
      const mid = (-90 + (index + .5) * slice) * Math.PI / 180;
      const lx = cx + radius * .68 * Math.cos(mid);
      const ly = cy + radius * .68 * Math.sin(mid);
      const words = String(prize.label).split(/\s+/);
      const lines = [];
      words.forEach(word => {
        const last = lines.length - 1;
        if (last >= 0 && `${lines[last]} ${word}`.length <= 10) lines[last] += ` ${word}`;
        else lines.push(word);
      });
      if (lines.length > 2) lines.splice(2, lines.length - 2, `${lines[1].slice(0, 7)}…`);
      const text = document.createElementNS(svgNS, 'text');
      text.setAttribute('class', 'standalone-wheel-label');
      text.setAttribute('x', lx);
      text.setAttribute('y', ly);
      text.setAttribute('text-anchor', 'middle');
      lines.forEach((line, lineIndex) => {
        const tspan = document.createElementNS(svgNS, 'tspan');
        tspan.setAttribute('x', lx);
        tspan.setAttribute('dy', lineIndex === 0 ? (lines.length > 1 ? '-.4em' : '.35em') : '1.15em');
        tspan.textContent = line;
        text.appendChild(tspan);
      });
      svg.appendChild(text);
    });
    disc.appendChild(svg);
  }

  drawWheel(prizes);

  const qualifyingUnit = root.dataset.qualifyingUnit || 'Plate';
  const qualifyingQty = Number(root.dataset.qualifyingQty || 2);
  const minAmount = Number(root.dataset.minAmount || 0);

  if (root.dataset.alreadyUsed) {
    setSpinDisabled(true);
    button.innerHTML = '<i class="bi bi-check2-circle"></i> Spin Already Used';
    status.textContent = `Reward used: ${root.dataset.usedPrize || 'Recorded'}`;
  } else if (!root.dataset.eligible) {
    setSpinDisabled(true);
    button.innerHTML = `<i class="bi bi-lock"></i> Add ${qualifyingQty} ${qualifyingUnit}s`;
    status.textContent = minAmount > 0
      ? `Add ${qualifyingQty}+ ${qualifyingUnit} item(s) & ₹${minAmount} order total on the Menu to unlock.`
      : `Add ${qualifyingQty}+ ${qualifyingUnit} item(s) on the Menu to unlock this wheel.`;
  }

  hubButton.addEventListener('click', () => button.click());
  button.addEventListener('click', async () => {
    if (spinning || button.disabled) return;
    if (!root.dataset.customerName) {
      status.textContent = 'Customer name is missing. Please return to the menu.';
      return;
    }
    spinning = true;
    setSpinDisabled(true);
    hubButton.innerHTML = '<i class="bi bi-arrow-repeat hub-spinning" aria-hidden="true"></i><span>WAIT</span>';
    hubButton.setAttribute('aria-label', 'The wheel is spinning');
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Spinning…';
    status.textContent = 'The wheel is finding your surprise…';

    try {
      const response = await fetch(`${root.dataset.base}/api/spin_discount.php`, {
        method: 'POST',
        headers: {'Content-Type':'application/json','Accept':'application/json'},
        body: JSON.stringify({csrf:root.dataset.csrf,request_token:root.dataset.requestToken,customer_name:root.dataset.customerName,items:basket})
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'The wheel could not spin.');

      drawWheel(data.prizes);
      const target = (360 - ((data.winner_index + .5) * (360 / data.prizes.length)) % 360) % 360;
      const disc = document.getElementById('standaloneWheel');
      disc.style.transform = `rotate(${360 * 8 + target}deg)`;

      await new Promise(resolve => setTimeout(resolve, 4800));
      status.textContent = `You won ${data.prize.label}!`;
      document.getElementById('spinPrizeLabel').textContent = data.prize.label;
      document.getElementById('spinPrizeMessage').textContent = data.prize.reward_type === 'none'
        ? 'Thanks for playing—your festive surprise has been recorded.'
        : 'Your reward is ready and will be applied to this order.';

      const returnUrl = new URL(`${root.dataset.base}/`, window.location.origin);
      returnUrl.searchParams.set('reward_token', data.discount_token);
      returnUrl.searchParams.set('request_token', root.dataset.requestToken);
      returnUrl.searchParams.set('customer_name', root.dataset.customerName);
      returnUrl.searchParams.set('basket', JSON.stringify(basket));
      document.getElementById('spinReturnButton').href = returnUrl.pathname + returnUrl.search;
      button.innerHTML = '<i class="bi bi-check2-circle"></i> Reward Won';
      setSpinDisabled(true);
      hubButton.innerHTML = '<i class="bi bi-check2" aria-hidden="true"></i><span>WON</span>';
      hubButton.setAttribute('aria-label', `Reward won: ${data.prize.label}`);
      celebrate();
      prizeModal.show();
    } catch (error) {
      status.textContent = error.message || 'Please try again.';
      setSpinDisabled(false);
      hubButton.innerHTML = '<i class="bi bi-stars" aria-hidden="true"></i><span>SPIN</span>';
      hubButton.setAttribute('aria-label', 'Spin the reward wheel');
      button.innerHTML = '<i class="bi bi-arrow-repeat"></i> Try Again';
    } finally {
      spinning = false;
    }
  });

  function celebrate() {
    const stage = document.querySelector('.spin-wheel-stage-wrap');
    const colors = ['#f2c96f','#c85a55','#2d8055','#fff6ce','#72a17d'];
    for (let i = 0; i < 36; i++) {
      const piece = document.createElement('span');
      piece.className = 'standalone-confetti';
      piece.style.setProperty('--x', `${Math.round(Math.random()*260-130)}px`);
      piece.style.setProperty('--y', `${Math.round(Math.random()*180+70)}px`);
      piece.style.setProperty('--r', `${Math.round(Math.random()*720-360)}deg`);
      piece.style.setProperty('--c', colors[i % colors.length]);
      piece.style.setProperty('--delay', `${Math.random()*180}ms`);
      stage.appendChild(piece);
      setTimeout(() => piece.remove(), 1500);
    }
  }
})();
