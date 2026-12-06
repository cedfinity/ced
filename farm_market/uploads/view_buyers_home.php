<div id="orders-drawer" class="<?php echo $openOrdersModal ? '' : 'hidden'; ?> fixed inset-0 z-50 bg-black/50 flex justify-end">
    <div class="w-full max-w-lg bg-white h-full shadow-2xl p-5 overflow-y-auto space-y-4">
        <div class="flex justify-between items-center border-b pb-3">
            <h2 class="font-black text-lg">My Orders</h2>
            <button type="button" onclick="toggleDrawer(false)" class="text-xs font-bold bg-stone-100 px-2.5 py-1 rounded-lg cursor-pointer">Close &times;</button>
        </div>

        <?php if ($msg && $openOrdersModal): ?>
            <div class="p-2.5 rounded-xl text-xs font-bold <?php echo $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'; ?>">
                <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-2 gap-2 bg-stone-100 p-1 rounded-xl text-xs font-bold">
            <a href="?orders_modal=1&orders_tab=active&order_q=<?php echo urlencode($orderSearch); ?>" class="text-center py-1.5 rounded-lg <?php echo $ordersTab === 'active' ? 'bg-emerald-800 text-white' : 'text-stone-700'; ?>">
                Active (<?php echo (int)$activeOrderCnt; ?>)
            </a>
            <a href="?orders_modal=1&orders_tab=history&order_q=<?php echo urlencode($orderSearch); ?>" class="text-center py-1.5 rounded-lg <?php echo $ordersTab === 'history' ? 'bg-emerald-800 text-white' : 'text-stone-700'; ?>">
                History (<?php echo (int)$historyOrderCnt; ?>)
            </a>
        </div>

        <?php if (!$orders): ?>
            <p class="text-xs text-stone-500 py-6 text-center">No orders in this tab yet.</p>
        <?php else: ?>
            <?php foreach ($orders as $o):
                $oid = (int)$o['id'];
                $st = $o['status'] ?? 'Pending';
            ?>
                <div class="border rounded-xl p-3 space-y-2 text-xs bg-stone-50">
                    <div class="flex justify-between items-start gap-2">
                        <div>
                            <b>Order #<?php echo $oid; ?></b>
                            <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-bold <?php echo $st === 'Out for Delivery' ? 'bg-amber-100 text-amber-950 border border-amber-300' : ($st === 'Cancelled' ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'); ?>">
                                <?php echo htmlspecialchars($st); ?>
                            </span>
                            <p class="text-stone-500 mt-0.5"><?php echo htmlspecialchars($o['delivery_address'] ?? ''); ?></p>
                        </div>
                        <b>&#8369;<?php echo number_format((float)$o['total_amount'], 2); ?></b>
                    </div>

                    <?php foreach ($itemsByOrd[$oid] ?? [] as $dit): ?>
                        <div class="flex justify-between bg-white p-2 rounded border">
                            <span><?php echo htmlspecialchars($dit['crop_name']); ?> (<?php echo number_format((float)$dit['quantity_kg'], 1); ?> kg)</span>
                            <b>&#8369;<?php echo number_format((float)$dit['subtotal'], 2); ?></b>
                        </div>
                    <?php endforeach; ?>

                    <div class="flex flex-wrap justify-between items-center gap-2 pt-1">
                        <?php if ($st === 'Pending'): ?>
                            <form method="POST" class="inline" onsubmit="return confirm('Cancel Order #<?php echo $oid; ?>?');">
                                <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                <button name="cancel_order" class="bg-red-100 hover:bg-red-200 text-red-900 font-bold px-2.5 py-1 rounded cursor-pointer">
                                    Cancel Order
                                </button>
                            </form>
                        <?php elseif ($st === 'Out for Delivery'): ?>
                            <span class="text-[11px] font-bold text-amber-900 bg-amber-100 border border-amber-300 px-2.5 py-1 rounded">
                                Out for Delivery &mdash; cannot be cancelled
                            </span>
                        <?php else: ?>
                            <span class="text-[11px] text-stone-500">Status: <b><?php echo htmlspecialchars($st); ?></b></span>
                        <?php endif; ?>

                        <div class="flex flex-wrap gap-2">
                            <?php if ($st === 'Completed'): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                    <button name="mark_order_received" class="bg-emerald-700 text-white font-bold px-2.5 py-1 rounded cursor-pointer">
                                        Order Received
                                    </button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" action="#basket" class="inline">
                                <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                <button name="reorder_order" class="bg-white border border-emerald-300 text-emerald-900 font-bold px-2.5 py-1 rounded cursor-pointer">
                                    Reorder
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<main class="max-w-7xl mx-auto px-4 py-7 grid lg:grid-cols-12 gap-8">
    <div class="lg:col-span-8 space-y-6">
        <h1 class="text-3xl font-black">Fresh Picks for <?php echo htmlspecialchars($user['name']); ?></h1>
        <?php if ($msg && !$openOrdersModal): ?>
            <div class="p-3 rounded-xl text-sm font-semibold <?php echo $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'; ?>">
                <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>
        <?php if ($receipt): ?>
            <div id="order-confirmation" class="bg-emerald-50 border-2 border-emerald-400 rounded-2xl p-4 flex justify-between items-center text-sm">
                <div><b>Order #<?php echo (int)$receipt['id']; ?> Confirmed</b> &middot; <?php echo htmlspecialchars($receipt['delivery_address']); ?></div>
                <div class="flex items-center gap-3">
                    <b>&#8369;<?php echo number_format((float)$receipt['total'], 2); ?></b>
                    <a href="?dismiss_receipt=1" class="bg-emerald-800 text-white text-xs font-bold px-3 py-1 rounded-lg">Done</a>
                </div>
            </div>
        <?php endif; ?>

        <form id="showcase" method="GET" class="bg-white p-4 rounded-2xl border space-y-3">
            <div class="flex gap-2">
                <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search crop, farm, or barangay..." class="flex-1 px-3 py-2 border rounded-xl text-sm">
                <button class="bg-emerald-800 text-white font-bold px-4 py-2 rounded-xl text-sm cursor-pointer">Search</button>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($cats as $c): ?>
                    <a href="?category=<?php echo urlencode($c); ?>&q=<?php echo urlencode($q); ?>" class="px-3 py-1 rounded-full text-xs font-bold <?php echo $cat === $c ? 'bg-emerald-800 text-white' : 'bg-stone-100 text-stone-700'; ?>">
                        <?php echo htmlspecialchars($c); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </form>

        <div class="grid sm:grid-cols-2 gap-4">
            <?php foreach ($products as $p):
                $price = (float)$p['price_per_kg'];
                $stock = (float)$p['stock_kg'];
                $pid = (int)$p['id'];
            ?>
                <div class="bg-white rounded-2xl border shadow-sm overflow-hidden flex flex-col justify-between">
                    <div>
                        <img src="<?php echo htmlspecialchars($p['image_url']); ?>" alt="" class="w-full h-40 object-cover bg-stone-100">
                        <div class="p-4 space-y-1">
                            <span class="text-xs font-bold text-emerald-800"><?php echo htmlspecialchars($p['location']); ?></span>
                            <h3 class="font-extrabold text-lg"><?php echo htmlspecialchars($p['crop_name']); ?></h3>
                            <p class="text-xs text-stone-500"><?php echo htmlspecialchars($p['farmer_name']); ?> &middot; <?php echo number_format($stock, 1); ?> kg left</p>
                            <p class="text-xl font-black text-emerald-900 pt-1">&#8369;<?php echo number_format($price, 2); ?> <span class="text-xs font-normal text-stone-500">/ kg</span></p>
                        </div>
                    </div>
                    <form method="POST" action="#basket" class="bg-stone-50 px-4 py-3 border-t flex gap-2">
                        <input type="hidden" name="product_id" value="<?php echo $pid; ?>">
                        <input type="number" name="quantity" step="0.5" min="0.5" max="<?php echo $stock; ?>" value="1" class="w-20 px-2 py-1 border rounded-lg text-sm bg-white">
                        <button name="add_to_cart" class="flex-1 bg-emerald-800 text-white text-xs font-bold py-2 rounded-lg cursor-pointer">+ Add to Basket</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <aside id="basket" class="lg:col-span-4">
        <div class="bg-white rounded-2xl border shadow-sm p-5 space-y-4 lg:sticky lg:top-20">
            <div class="flex justify-between items-center">
                <h2 class="font-extrabold text-lg">Basket (<?php echo count($_SESSION['cart']); ?>)</h2>
                <?php if ($_SESSION['cart']): ?><a href="?clear_cart=1" class="text-xs text-red-600">Clear</a><?php endif; ?>
            </div>
            <?php if (!$_SESSION['cart']): ?>
                <p class="text-sm text-stone-500 py-6 text-center">Your basket is empty.</p>
            <?php else:
                $grand = 0;
                $maxFee = 0;
                foreach ($_SESSION['cart'] as $id => $i):
                    $sub = $i['price'] * $i['qty'];
                    $grand += $sub;
                    $maxFee = max($maxFee, (float)($i['delivery_fee'] ?? 0));
            ?>
                <div class="flex justify-between items-center text-sm py-2 border-t">
                    <div><b><?php echo htmlspecialchars($i['name']); ?></b><br><span class="text-xs text-stone-500"><?php echo $i['qty']; ?> kg &times; &#8369;<?php echo number_format($i['price'], 2); ?></span></div>
                    <div class="flex items-center gap-2"><b>&#8369;<?php echo number_format($sub, 2); ?></b><a href="?remove=<?php echo $id; ?>" class="text-red-600 text-xs font-bold">&times;</a></div>
                </div>
            <?php endforeach; ?>
                <div class="border-t pt-3 font-black text-lg flex justify-between">
                    <span>Total</span>
                    <span class="text-emerald-900">&#8369;<?php echo number_format($grand + $maxFee, 2); ?></span>
                </div>
                <form method="POST" class="space-y-2.5 text-sm">
                    <input type="text" name="buyer_name" required value="<?php echo htmlspecialchars($user['name']); ?>" placeholder="Full name" class="w-full px-3 py-2 border rounded-xl">
                    <input type="text" name="buyer_contact" required placeholder="Contact number" class="w-full px-3 py-2 border rounded-xl">
                    <select name="fulfillment_type" class="w-full px-3 py-2 border rounded-xl bg-white">
                        <option value="Local Delivery">Local Delivery (+&#8369;<?php echo number_format($maxFee, 2); ?>)</option>
                        <option value="Canlaon Market Meetup">Canlaon Market Meetup (&#8369;0.00)</option>
                        <option value="Farm Pickup">Farm Pickup (&#8369;0.00)</option>
                    </select>
                    <select name="payment_method" class="w-full px-3 py-2 border rounded-xl bg-white">
                        <option value="Cash on Delivery (COD)">Cash on Delivery (COD)</option>
                        <option value="Cash on Pickup">Cash on Pickup</option>
                        <option value="GCash">GCash</option>
                        <option value="Maya">Maya</option>
                    </select>
                    <textarea name="delivery_address" rows="2" required placeholder="Barangay / meetup / pickup details" class="w-full px-3 py-2 border rounded-xl"><?php echo htmlspecialchars($user['location'] ?? ''); ?></textarea>
                    <button name="checkout" class="w-full bg-amber-600 text-white font-bold py-2.5 rounded-xl cursor-pointer">Place Order</button>
                </form>
            <?php endif; ?>
        </div>
    </aside>
</main>