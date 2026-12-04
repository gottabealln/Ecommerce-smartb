(() => {
    const products = window.SMARTB_PRODUCTS || [];
    let activeCategory = 'All';
    let searchQuery = '';
    let sortBy = 'featured';
    const cart = new Map();

    const grid = document.getElementById('productGrid');
    const countEl = document.getElementById('productCount');
    const emptyState = document.getElementById('emptyState');
    const searchInput = document.getElementById('storeSearch');
    const searchInputMobile = document.getElementById('storeSearchMobile');
    const sortSelect = document.getElementById('sortSelect');
    const cartBadge = document.getElementById('cartBadge');
    const cartItemsEl = document.getElementById('cartItems');
    const cartSubtotalEl = document.getElementById('cartSubtotal');
    const checkoutBtn = document.getElementById('checkoutBtn');

    function formatPrice(val) {
        const num = Number(val);
        const isWhole = Math.abs(num - Math.round(num)) < 0.005;
        return '₹' + num.toLocaleString('en-IN', {
            minimumFractionDigits: isWhole ? 0 : 2,
            maximumFractionDigits: 2,
        });
    }

    function applyFilters() {
        const cards = Array.from(grid.querySelectorAll('.product-col'));
        let visible = [];

        cards.forEach((col) => {
            const cat = col.dataset.category;
            const name = col.dataset.name.toLowerCase();
            const matchCat = activeCategory === 'All' || cat === activeCategory;
            const matchSearch = !searchQuery || name.includes(searchQuery) || cat.toLowerCase().includes(searchQuery);

            if (matchCat && matchSearch) {
                col.classList.remove('d-none');
                visible.push(col);
            } else {
                col.classList.add('d-none');
            }
        });

        visible.sort((a, b) => {
            if (sortBy === 'price-asc') return Number(a.dataset.price) - Number(b.dataset.price);
            if (sortBy === 'price-desc') return Number(b.dataset.price) - Number(a.dataset.price);
            if (sortBy === 'rating') return Number(b.dataset.rating) - Number(a.dataset.rating);
            return Number(a.dataset.id) - Number(b.dataset.id);
        });

        visible.forEach((col) => grid.appendChild(col));
        countEl.textContent = `${visible.length} ${visible.length === 1 ? 'product' : 'products'} available`;
        emptyState.classList.toggle('d-none', visible.length > 0);
    }

    document.querySelectorAll('.category-tile').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.category-tile').forEach((b) => b.classList.remove('active'));
            btn.classList.add('active');
            activeCategory = btn.dataset.category;
            applyFilters();
        });
    });

    function bindSearch(inputEl, mirrorEl) {
        if (!inputEl) return;
        inputEl.addEventListener('input', (e) => {
            searchQuery = e.target.value.trim().toLowerCase();
            if (mirrorEl && mirrorEl.value !== e.target.value) {
                mirrorEl.value = e.target.value;
            }
            applyFilters();
        });
    }
    bindSearch(searchInput, searchInputMobile);
    bindSearch(searchInputMobile, searchInput);

    if (sortSelect) {
        sortSelect.addEventListener('change', (e) => {
            sortBy = e.target.value;
            applyFilters();
        });
    }

    function renderCart() {
        let totalQty = 0;
        let subtotal = 0;

        if (cart.size === 0) {
            cartItemsEl.innerHTML = `
                <div class="text-center py-5 text-gv-muted">
                    <i class="bi bi-bag fs-1 text-gv-blue opacity-50 d-block mb-2"></i>
                    <p class="mb-0 fw-semibold">Your cart is empty</p>
                    <small>Tap the bag icon on any product to add it.</small>
                </div>`;
            cartBadge.textContent = '0';
            cartSubtotalEl.textContent = '₹0';
            checkoutBtn.disabled = true;
            return;
        }

        let html = '<div class="d-flex flex-column gap-3">';
        cart.forEach((qty, id) => {
            const p = products.find((item) => item.id === id);
            if (!p) return;
            totalQty += qty;
            subtotal += p.price * qty;

            html += `
                <div class="gv-cart-item d-flex gap-3 align-items-center">
                    <img src="${p.image}" alt="${p.name}" class="rounded-3 object-fit-cover" style="width:62px;height:62px;">
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-semibold text-truncate small">${p.name}</div>
                        <div class="text-gv-blue fw-bold small">${formatPrice(p.price)}</div>
                    </div>
                    <div class="gv-qty-pill">
                        <button type="button" class="cart-dec" data-id="${p.id}">−</button>
                        <span class="px-1 small fw-semibold">${qty}</span>
                        <button type="button" class="cart-inc" data-id="${p.id}">+</button>
                    </div>
                </div>`;
        });
        html += '</div>';

        cartItemsEl.innerHTML = html;
        cartBadge.textContent = String(totalQty);
        cartSubtotalEl.textContent = formatPrice(subtotal);
        checkoutBtn.disabled = false;

        cartItemsEl.querySelectorAll('.cart-inc').forEach((btn) => {
            btn.addEventListener('click', () => addToCart(Number(btn.dataset.id), 1));
        });
        cartItemsEl.querySelectorAll('.cart-dec').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.dataset.id);
                const next = (cart.get(id) || 0) - 1;
                if (next <= 0) cart.delete(id);
                else cart.set(id, next);
                renderCart();
            });
        });
    }

    function addToCart(id, qty = 1) {
        cart.set(id, (cart.get(id) || 0) + qty);
        renderCart();
    }

    document.querySelectorAll('.add-to-cart-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            addToCart(Number(btn.dataset.id), 1);
            const original = btn.innerHTML;
            btn.innerHTML = '<i class="bi bi-check2"></i><span>Added</span>';
            btn.classList.add('added');
            setTimeout(() => {
                btn.innerHTML = original;
                btn.classList.remove('added');
            }, 900);
        });
    });

    // Express Buy Now & Cart Checkout Modal
    const bnModalEl    = document.getElementById('buyNowModal');
    const bnModal      = bnModalEl ? new bootstrap.Modal(bnModalEl) : null;
    const bnForm       = document.getElementById('buyNowForm');
    const bnSuccessBox = document.getElementById('bnSuccessBox');
    const bnErrorBox   = document.getElementById('bnErrorBox');
    let checkoutMode   = 'single'; // 'single' | 'cart'
    let bnProduct      = null;

    function resetCheckoutModalUI() {
        bnForm?.classList.remove('d-none');
        bnSuccessBox?.classList.add('d-none');
        bnErrorBox?.classList.add('d-none');
    }

    document.querySelectorAll('.buy-now-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const p = products.find((item) => item.id === Number(btn.dataset.id));
            if (!p || !bnModal) return;
            checkoutMode = 'single';
            bnProduct = p;
            resetCheckoutModalUI();
            document.getElementById('bnImage').src = p.image;
            document.getElementById('bnTitle').textContent = p.name;
            document.getElementById('bnPrice').textContent = formatPrice(p.price);
            bnModal.show();
        });
    });

    document.getElementById('checkoutBtn')?.addEventListener('click', () => {
        if (cart.size === 0 || !bnModal) return;
        checkoutMode = 'cart';
        bnProduct = null;
        resetCheckoutModalUI();
        let totalQty = 0;
        let subtotal = 0;
        let firstImg = '';
        cart.forEach((qty, id) => {
            const p = products.find((item) => item.id === id);
            if (!p) return;
            if (!firstImg) firstImg = p.image;
            totalQty += qty;
            subtotal += p.price * qty;
        });
        document.getElementById('bnImage').src = firstImg;
        document.getElementById('bnTitle').textContent = `Cart Checkout (${totalQty} ${totalQty === 1 ? 'item' : 'items'})`;
        document.getElementById('bnPrice').textContent = formatPrice(subtotal);
        bootstrap.Offcanvas.getInstance(document.getElementById('cartDrawer'))?.hide();
        bnModal.show();
    });

    bnForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const vendorId = Number(window.SMARTB_VENDOR_ID || 0);
        const items = [];
        if (checkoutMode === 'cart') {
            cart.forEach((qty, id) => items.push({ id, qty }));
        } else if (bnProduct) {
            items.push({ id: bnProduct.id, qty: 1 });
        }

        if (vendorId <= 0 || items.length === 0) {
            bnModal?.hide();
            alert('Demo preview checkout! Publish your store to accept live buyer orders.');
            return;
        }

        const fd = new FormData(bnForm);
        const submitBtn = document.getElementById('bnSubmitBtn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Placing Order...';
        }
        bnErrorBox?.classList.add('d-none');

        try {
            const resp = await fetch('api/place_order.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    vendor_id: vendorId,
                    buyer_name: fd.get('buyer_name') || '',
                    buyer_email: fd.get('buyer_email') || '',
                    buyer_phone: fd.get('buyer_phone') || '',
                    shipping_address: fd.get('shipping_address') || '',
                    city: fd.get('city') || '',
                    pincode: fd.get('pincode') || '',
                    payment_method: fd.get('payment_method') || 'cod',
                    items
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                throw new Error(data.error || 'Could not place order.');
            }

            if (checkoutMode === 'cart') {
                cart.clear();
                renderCart();
            }

            const codeEl = document.getElementById('bnOrderCode');
            const linkEl = document.getElementById('bnTrackLink');
            if (codeEl) codeEl.textContent = data.order_code;
            if (linkEl) linkEl.href = data.track_url;
            bnForm.classList.add('d-none');
            bnSuccessBox?.classList.remove('d-none');
        } catch (err) {
            if (bnErrorBox) {
                bnErrorBox.textContent = err.message || 'Order failed. Please try again.';
                bnErrorBox.classList.remove('d-none');
            }
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = 'Confirm Order <i class="bi bi-check2-circle ms-1"></i>';
            }
        }
    });

    // Quick View Modal
    const qvModalEl = document.getElementById('quickViewModal');
    const qvModal = qvModalEl ? new bootstrap.Modal(qvModalEl) : null;
    let qvProductId = null;

    document.querySelectorAll('.quick-view-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const p = products.find((item) => item.id === Number(btn.dataset.id));
            if (!p || !qvModal) return;
            qvProductId = p.id;
            document.getElementById('qvImage').src = p.image;
            document.getElementById('qvCategory').textContent = p.category;
            document.getElementById('qvTitle').textContent = p.name;
            document.getElementById('qvPrice').textContent = formatPrice(p.price);
            const qvOrig = document.getElementById('qvOriginalPrice');
            const qvBadge = document.getElementById('qvDiscountBadge');
            if (qvOrig && qvBadge) {
                if (p.original_price && p.original_price > p.price) {
                    const pct = Math.round(((p.original_price - p.price) / p.original_price) * 100);
                    qvOrig.textContent = formatPrice(p.original_price);
                    qvOrig.classList.remove('d-none');
                    qvBadge.textContent = `${pct}% OFF`;
                    qvBadge.classList.remove('d-none');
                } else {
                    qvOrig.classList.add('d-none');
                    qvBadge.classList.add('d-none');
                }
            }
            document.getElementById('qvRating').textContent = `${p.rating} (${p.reviews} reviews)`;
            document.getElementById('qvDesc').textContent = p.description;
            document.getElementById('qvStock').textContent = `${p.stock} in stock — ships from seller`;
            qvModal.show();
        });
    });

    const qvAddBtn = document.getElementById('qvAddBtn');
    if (qvAddBtn) {
        qvAddBtn.addEventListener('click', () => {
            if (qvProductId) {
                addToCart(qvProductId, 1);
                qvModal.hide();
                const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('cartDrawer'));
                offcanvas.show();
            }
        });
    }

    // Share store button
    const shareBtn = document.getElementById('shareStoreBtn');
    if (shareBtn) {
        shareBtn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(window.location.href);
                shareBtn.innerHTML = '<i class="bi bi-check2 me-1 text-success"></i>Copied!';
                setTimeout(() => {
                    shareBtn.innerHTML = '<i class="bi bi-share me-1 text-gv-blue"></i>Share Store';
                }, 1500);
            } catch {
                alert('Store link: ' + window.location.href);
            }
        });
    }

    renderCart();
})();
