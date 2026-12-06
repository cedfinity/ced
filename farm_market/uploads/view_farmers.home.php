<header class="bg-gradient-to-r from-emerald-950 via-teal-900 to-emerald-800 text-white py-7 px-4 border-b-4 border-amber-400">
    <div class="max-w-7xl mx-auto flex flex-wrap justify-between items-center gap-4">
        <div>
            <span class="inline-block text-[11px] font-extrabold uppercase tracking-wider bg-white/15 text-amber-300 px-3 py-0.5 rounded-full mb-1.5">Grower Snapshot &amp; Earnings</span>
            <h1 class="text-3xl font-black">Mabuhay, <?= htmlspecialchars($user['name']) ?>!</h1>
            <p class="text-emerald-100/85 text-sm">Track realized earnings, inventory value, buyer reviews, and order messages in one place.</p>
        </div>
        <a href="farmer_portal.php" class="bg-amber-400 hover:bg-amber-300 text-stone-950 font-extrabold px-5 py-3 rounded-2xl text-sm shadow">Manage My Products →</a>
    </div>
</header>

<main class="max-w-7xl mx-auto px-4 py-8 space-y-6">
    <?php if ($msg): ?>
        <div class="p-3.5 rounded-xl text-sm font-semibold <?= $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>
    <?php if ($restockWaiters): ?>
        <div class="bg-amber-50 border border-amber-300 rounded-2xl p-3.5 flex flex-wrap justify-between items-center gap-2 text-xs">
            <div class="flex items-center gap-2 font-bold text-amber-950"><?= icon('bell', 'w-4 h-4 text-amber-600') ?><span>Buyers waiting for restock: <?= implode(', ', array_map(fn($w) => "{$w['crop_name']} ({$w['waiters']} buyer/s)", $restockWaiters)) ?></span></div>
            <a href="farmer_portal.php" class="bg-amber-500 text-stone-950 font-extrabold px-3 py-1 rounded-lg">Restock Now →</a>
        </div>
    <?php endif; ?>

    <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white p-4 rounded-2xl border shadow-sm border-l-4 border-l-emerald-700"><p class="text-[11px] uppercase text-stone-500 font-bold">Realized Earnings</p><p class="text-2xl font-black text-emerald-900 mt-1">₱<?= number_format((float)$earningsStats['realized_rev'], 2) ?></p><p class="text-[11px] text-stone-500 mt-0.5"><?= (int)$earningsStats['completed_orders'] ?> completed · <?= number_format((float)$earningsStats['sold_kg'], 1) ?> kg sold</p></div>
        <div class="bg-white p-4 rounded-2xl border shadow-sm border-l-4 border-l-teal-600"><p class="text-[11px] uppercase text-stone-500 font-bold">Active Inventory Value</p><p class="text-2xl font-black text-teal-800 mt-1">₱<?= number_format($totalValue, 2) ?></p><p class="text-[11px] text-stone-500 mt-0.5"><?= number_format($totalKg, 1) ?> kg across <?= count($allFarmerProducts) ?> crop(s)</p></div>
        <div class="bg-white p-4 rounded-2xl border shadow-sm border-l-4 border-l-sky-600"><p class="text-[11px] uppercase text-stone-500 font-bold">Top-Selling Crop</p><p class="text-lg font-black text-stone-900 mt-1 truncate"><?= $topCrop ? htmlspecialchars($topCrop['crop_name']) : 'No sales yet' ?></p><p class="text-[11px] text-stone-500 mt-0.5"><?= $topCrop ? number_format((float)$topCrop['kg_sold'], 1) . ' kg · ₱' . number_format((float)$topCrop['rev'], 2) : 'Awaiting first order' ?></p></div>
        <div class="bg-white p-4 rounded-2xl border shadow-sm border-l-4 border-l-amber-500"><p class="text-[11px] uppercase text-stone-500 font-bold">Buyer Rating (<?= count($allFarmerReviews) ?>)</p><div class="flex items-center gap-2 mt-1"><p class="text-2xl font-black text-amber-600"><?= $allFarmerReviews ? number_format($avgFarmerRating, 1) : '—' ?></p><?php if ($allFarmerReviews): ?><?= stars($avgFarmerRating, 'w-3.5 h-3.5') ?><?php endif; ?></div><p class="text-[11px] text-stone-500 mt-0.5"><?= (int)$earningsStats['unique_buyers'] ?> happy buyer(s)</p></div>
        <div class="bg-white p-4 rounded-2xl border shadow-sm border-l-4 border-l-rose-500"><p class="text-[11px] uppercase text-stone-500 font-bold">Open Orders</p><p class="text-2xl font-black text-rose-600 mt-1"><?= $pendingCount ?></p><p class="text-[11px] text-stone-500 mt-0.5">Needs prep or delivery</p></div>
    </div>

    <div class="grid lg:grid-cols-12 gap-6 items-start">
        <section class="lg:col-span-7 bg-white rounded-2xl border p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-2">
                <h2 class="font-black text-lg">My Harvest Stock</h2>
                <input type="text" id="farmer-crop-search" oninput="filterFarmerCrops()" placeholder="Search crop or barangay..." class="px-3 py-1.5 border rounded-xl text-xs w-52">
            </div>
            <?php if ($farmerCats): ?>
                <div class="flex flex-wrap gap-1.5" id="farmer-cat-pills">
                    <button type="button" onclick="setFarmerCat('All')" data-fcat="All" class="fcat-btn px-3 py-1 rounded-full text-xs font-bold cursor-pointer bg-emerald-800 text-white">All (<?= count($allFarmerProducts) ?>)</button>
                    <?php foreach ($farmerCats as $fc): ?>
                        <button type="button" onclick="setFarmerCat('<?= htmlspecialchars($fc, ENT_QUOTES) ?>')" data-fcat="<?= htmlspecialchars($fc) ?>" class="fcat-btn px-3 py-1 rounded-full text-xs font-bold cursor-pointer bg-stone-100 text-stone-700 hover:bg-emerald-50"><?= htmlspecialchars($fc) ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!$allFarmerProducts): ?>
                <p class="text-xs text-stone-500 py-4">You haven't published any crops under <b><?= htmlspecialchars($user['name']) ?></b> yet.</p>
            <?php else: ?>
                <div class="divide-y text-sm" id="farmer-crop-list">
                    <?php foreach ($allFarmerProducts as $idx => $fp):
                        $fpid = (int)$fp['id']; $pricePerKg = (float)$fp['price_per_kg']; $stockKg = (float)$fp['stock_kg'];
                        $pct = $stockKg <= 0 ? 0 : min(100, max(8, round(($stockKg / $maxStock) * 100)));
                        $cropRevs = $reviewsByPid[$fpid] ?? [];
                        $avgRev = $cropRevs ? array_sum(array_column($cropRevs, 'rating')) / count($cropRevs) : 0.0;
                        [$freshLabel, $freshCss] = freshnessBadge($fp['harvest_date'] ?? null, (int)($fp['shelf_life_days'] ?? 4));
                    ?>
                        <div class="py-3 farmer-crop-row space-y-2.5" data-cat="<?= htmlspecialchars($fp['category']) ?>" data-search="<?= htmlspecialchars(strtolower($fp['crop_name'] . ' ' . $fp['location'] . ' ' . $fp['category'])) ?>">
                            <div class="flex justify-between items-center gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <img src="<?= htmlspecialchars($fp['image_url']) ?>" alt="" class="w-14 h-14 rounded-xl object-cover border bg-stone-100 shrink-0">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <p class="font-bold text-stone-900 truncate"><?= htmlspecialchars($fp['crop_name']) ?></p>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full <?= $stockKg <= 0 ? 'bg-red-100 text-red-900' : ($stockKg <= 15 ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-900') ?>"><?= $stockKg <= 0 ? 'Sold Out' : ($stockKg <= 15 ? 'Low Stock' : 'Healthy') ?></span>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border <?= $freshCss ?>"><?= htmlspecialchars($freshLabel) ?></span>
                                        </div>
                                        <p class="text-xs text-stone-500 mt-0.5"><?= htmlspecialchars($fp['location']) ?> · <?= htmlspecialchars($fp['fulfillment_mode'] ?? 'Pickup / Delivery') ?></p>
                                        <div class="w-40 h-1.5 bg-stone-100 rounded-full overflow-hidden mt-1"><div class="h-full bg-emerald-600" style="width:<?= $pct ?>%"></div></div>
                                    </div>
                                </div>
                                <div class="text-right shrink-0 space-y-1">
                                    <div class="font-bold text-emerald-900">₱<?= number_format($pricePerKg, 2) ?>/kg · <?= number_format($stockKg, 1) ?> kg</div>
                                    <button type="button" onclick="toggleCropDetail(<?= $fpid ?>)" class="inline-flex items-center gap-1 text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-900 px-2.5 py-0.5 rounded-lg cursor-pointer">Inspect &amp; Reviews (<?= count($cropRevs) ?>)</button>
                                </div>
                            </div>
                            <div id="crop-detail-<?= $fpid ?>" class="<?= $idx === 0 ? '' : 'hidden ' ?>bg-stone-50 border border-stone-200 rounded-xl p-3 text-xs space-y-2.5">
                                <div class="flex flex-wrap justify-between gap-2 font-semibold text-stone-700">
                                    <span>Full Stock Value: <b class="text-emerald-900">₱<?= number_format($pricePerKg * $stockKg, 2) ?></b></span>
                                    <span>Rating: <?= $cropRevs ? stars($avgRev, 'w-3 h-3') . ' <b>' . number_format($avgRev, 1) . '/5</b>' : '<span class="text-stone-400">No reviews yet</span>' ?></span>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 bg-white border rounded-lg px-2.5 py-1.5">
                                    <label class="font-semibold text-stone-600">Simulate batch sale (kg):</label>
                                    <div class="flex items-center gap-2">
                                        <input type="number" step="0.5" min="0.5" max="<?= max(1, $stockKg) ?>" value="1" oninput="calcSale(<?= $fpid ?>, <?= $pricePerKg ?>, this.value)" class="w-20 px-2 py-0.5 border rounded text-xs font-bold">
                                        <span class="font-extrabold text-emerald-800" id="sale-out-<?= $fpid ?>">₱<?= number_format($pricePerKg, 2) ?></span>
                                    </div>
                                </div>
                                <?php foreach (array_slice($cropRevs, 0, 3) as $cr): ?>
                                    <div class="bg-white border rounded-lg p-2 space-y-1">
                                        <div class="flex justify-between items-center"><span><?= stars((float)$cr['rating'], 'w-3 h-3') ?> <b class="ml-1"><?= (int)$cr['rating'] ?>/5</b></span><span class="text-[10px] font-semibold text-stone-500"><?= htmlspecialchars($cr['buyer_name']) ?></span></div>
                                        <p class="text-stone-600"><?= htmlspecialchars($cr['comment']) ?></p>
                                        <?php if (!empty($cr['image_url'])): ?><img src="<?= htmlspecialchars($cr['image_url']) ?>" alt="" class="w-full h-24 object-cover rounded-lg"><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <div class="lg:col-span-5 space-y-6">
            <section class="bg-white rounded-2xl border p-5 shadow-sm space-y-3.5">
                <div class="flex justify-between items-center"><h2 class="font-black text-lg flex items-center gap-1.5"><?= icon('star', 'w-4 h-4 text-amber-400') ?> Buyer Reviews</h2><span class="text-xs font-bold text-stone-500"><?= count($allFarmerReviews) ?> total</span></div>
                <?php if (!$allFarmerReviews): ?>
                    <p class="text-xs text-stone-500 py-3">No buyer reviews on your crops yet.</p>
                <?php else: ?>
                    <div class="divide-y text-xs max-h-72 overflow-y-auto pr-1">
                        <?php foreach (array_slice($allFarmerReviews, 0, 8) as $fr): ?>
                            <div class="py-2.5 space-y-1.5">
                                <div class="flex justify-between items-center gap-2">
                                    <div class="flex items-center gap-1.5"><?= stars((float)$fr['rating'], 'w-3.5 h-3.5') ?><b><?= (int)$fr['rating'] ?>/5</b><span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-900 font-bold text-[10px]"><?= htmlspecialchars($fr['crop_name']) ?></span></div>
                                    <span class="text-[11px] font-semibold text-stone-500"><?= htmlspecialchars($fr['buyer_name']) ?></span>
                                </div>
                                <p class="text-stone-700"><?= htmlspecialchars($fr['comment']) ?></p>
                                <?php if (!empty($fr['image_url'])): ?><img src="<?= htmlspecialchars($fr['image_url']) ?>" alt="" class="w-full h-24 object-cover rounded-xl border"><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="bg-white rounded-2xl border p-5 shadow-sm space-y-4">
                <div class="flex justify-between items-center"><h2 class="font-black text-lg">Orders &amp; Buyer Chat</h2><span class="text-xs font-bold text-stone-500"><?= count($farmerOrders) ?> total</span></div>
                <div class="flex flex-wrap gap-1.5" id="farmer-ord-pills">
                    <?php foreach (['All', 'Pending', 'Ready for Pickup', 'Out for Delivery', 'Completed', 'Order Received', 'Cancelled'] as $ost): ?>
                        <button type="button" onclick="setFarmerOrdStatus('<?= $ost ?>')" data-ost="<?= $ost ?>" class="ford-btn px-2.5 py-1 rounded-full text-[11px] font-bold cursor-pointer <?= $ost === 'All' ? 'bg-amber-500 text-stone-950' : 'bg-stone-100 text-stone-700 hover:bg-amber-50' ?>"><?= $ost ?></button>
                    <?php endforeach; ?>
                </div>
                <?php if (!$farmerOrders): ?>
                    <p class="text-xs text-stone-500 py-4">No buyer orders containing your crops yet.</p>
                <?php else: ?>
                    <div class="divide-y text-sm" id="farmer-ord-list">
                        <?php foreach ($farmerOrders as $fo):
                            $foid = (int)$fo['id']; $stVal = $fo['status'] ?? 'Pending'; $oMsgs = $farmerMsgsByOrd[$foid] ?? [];
                        ?>
                            <div class="py-3 space-y-2 farmer-ord-row" data-ostatus="<?= htmlspecialchars($stVal) ?>">
                                <div class="flex justify-between items-start gap-2">
                                    <div>
                                        <p class="font-bold">#<?= $foid ?> · <?= htmlspecialchars($fo['buyer_name']) ?></p>
                                        <span class="text-xs font-semibold <?= $stVal === 'Cancelled' ? 'text-red-600' : 'text-amber-700' ?>"><?= htmlspecialchars($stVal) ?> · <?= htmlspecialchars($fo['payment_method'] ?? 'COD') ?> (<?= htmlspecialchars($fo['fulfillment_type'] ?? 'Delivery') ?>)</span>
                                        <?php if (!empty($fo['payment_ref'])): ?><p class="text-[11px] text-emerald-800 font-semibold">Ref: <?= htmlspecialchars($fo['payment_ref']) ?></p><?php endif; ?>
                                        <?php if (!empty($fo['issue_report'])): ?><p class="text-[11px] bg-red-50 text-red-800 border border-red-200 rounded px-2 py-0.5 mt-1">Issue: <?= htmlspecialchars($fo['issue_report']) ?></p><?php endif; ?>
                                    </div>
                                    <b class="text-emerald-900">₱<?= number_format((float)$fo['total_amount'], 2) ?></b>
                                </div>
                                <div class="bg-stone-50 border rounded-xl p-2 text-xs space-y-1.5">
                                    <?php foreach ($oMsgs as $om): ?>
                                        <div class="flex justify-between gap-2"><span><b><?= htmlspecialchars($om['sender_name']) ?>:</b> <?= htmlspecialchars($om['message']) ?></span><span class="text-[10px] text-stone-400 shrink-0"><?= htmlspecialchars($om['sender_role']) ?></span></div>
                                    <?php endforeach; ?>
                                    <form method="POST" class="flex gap-1.5">
                                        <input type="hidden" name="order_id" value="<?= $foid ?>">
                                        <input type="text" name="order_message" required placeholder="Reply to buyer..." class="flex-1 px-2 py-1 border rounded-lg bg-white text-xs">
                                        <button type="submit" name="farmer_send_msg" class="bg-emerald-800 text-white font-bold px-2.5 py-1 rounded-lg cursor-pointer">Send</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>

<script>
let activeFarmerCat = 'All';
function setFarmerCat(cat) {
    activeFarmerCat = cat;
    document.querySelectorAll('.fcat-btn').forEach(b => {
        const m = b.getAttribute('data-fcat') === cat;
        b.className = 'fcat-btn px-3 py-1 rounded-full text-xs font-bold cursor-pointer ' + (m ? 'bg-emerald-800 text-white' : 'bg-stone-100 text-stone-700 hover:bg-emerald-50');
    });
    filterFarmerCrops();
}
function filterFarmerCrops() {
    const q = (document.getElementById('farmer-crop-search')?.value || '').toLowerCase().trim();
    document.querySelectorAll('.farmer-crop-row').forEach(row => {
        const ok = (activeFarmerCat === 'All' || row.getAttribute('data-cat') === activeFarmerCat) && (!q || (row.getAttribute('data-search') || '').includes(q));
        row.classList.toggle('hidden', !ok);
    });
}
function toggleCropDetail(id) { document.getElementById('crop-detail-' + id)?.classList.toggle('hidden'); }
function calcSale(id, price, kg) { const el = document.getElementById('sale-out-' + id); if (el) el.textContent = '₱' + (Math.max(0, parseFloat(kg) || 0) * price).toFixed(2); }
function setFarmerOrdStatus(st) {
    document.querySelectorAll('.ford-btn').forEach(b => {
        const m = b.getAttribute('data-ost') === st;
        b.className = 'ford-btn px-2.5 py-1 rounded-full text-[11px] font-bold cursor-pointer ' + (m ? 'bg-amber-500 text-stone-950' : 'bg-stone-100 text-stone-700 hover:bg-amber-50');
    });
    document.querySelectorAll('.farmer-ord-row').forEach(row => row.classList.toggle('hidden', st !== 'All' && row.getAttribute('data-ostatus') !== st));
}
</script>