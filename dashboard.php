<?php
// =============================================================
// Dashboard: the month at a glance.
//   1. KPI tiles: total balance, money in, money out, left to spend
//   2. Where the month's money went, split by category
//      and a cash-flow chart for the last 6 months (an SVG drawn in PHP)
//   3. Spending vs budget bars
//   4. Recent transactions, a savings goal and the accounts
//
// This page only reads data. Every number comes from the database
// each time the page loads, so it is always up to date.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/queries.php';
$userId = require_login();
post_due_recurring($db, $userId);   // add any recurring payments due by today

$month = month_from_url();

// ---------- 1. KPI numbers ----------
$accounts = get_accounts($db, $userId);
$totalBalance = array_sum(array_column($accounts, 'balance'));

// Six months of totals, ending with the chosen month.
$monthly = get_monthly_totals($db, $userId, shift_month($month, -5), $month);
$thisMonth = $monthly[$month];
$moneyIn  = $thisMonth['income'];
$moneyOut = $thisMonth['expense'];
$leftToSpend = $moneyIn - $moneyOut;
$spentShare = $moneyIn > 0 ? $moneyOut / $moneyIn * 100 : 0;   // % of this month's income already spent
$monthName = date('F', strtotime($month . '-01'));

// ---------- 2. Cash-flow chart ----------
// The chart is 560 x 230 units. The zero line is at y = 115;
// a bar for the scale's top value is 90 units tall
// (up for money in, down for money out).
$scaleTop = nice_max(max(array_merge(array_column($monthly, 'income'), array_column($monthly, 'expense'))));
function bar_height($value, $scaleTop)
{
    return round($value / $scaleTop * 90, 1);
}

// ---------- 2b. Spending by category ----------
// The five biggest categories get their own colour; any others are
// added together as "Everything else" so the bar stays readable.
$byCategory = get_spending_by_category($db, $userId, $month);
if (count($byCategory) > 6) {
    $rest = array_slice($byCategory, 5);
    $byCategory = array_slice($byCategory, 0, 5);
    $byCategory[] = ['name' => 'Everything else (' . count($rest) . ')', 'icon' => '➕', 'spent' => array_sum(array_column($rest, 'spent'))];
}
// Darkest colour for the biggest share, lighter as the shares get smaller.
$categoryColours = ['#261A3B', '#6A4BC4', '#9C8BC9', '#CFC3EE', '#E4DCF6', '#F1EEF6'];

// ---------- 3. Spending vs budget ----------
$budgets = get_budget_progress($db, $userId, $month);
// All tracks share one scale (the biggest limit or spend), so bars can be compared.
$budgetScale = 1;
foreach ($budgets as $budget) {
    $budgetScale = max($budgetScale, $budget['monthly_limit'], $budget['spent']);
}

// ---------- 4. Recent transactions and a goal ----------
$stmt = $db->prepare("
    SELECT t.amount, t.description, t.transaction_date,
           c.name AS category_name, c.icon AS category_icon, c.type, p.name AS parent_name,
           a.name AS account_name, a.icon AS account_icon
    FROM transactions t
    JOIN categories c ON c.id = t.category_id
    LEFT JOIN categories p ON p.id = c.parent_id
    JOIN accounts a ON a.id = t.account_id
    WHERE t.user_id = ? AND DATE_FORMAT(t.transaction_date, '%Y-%m') = ?
    ORDER BY t.transaction_date DESC, t.id DESC
    LIMIT 6");
$stmt->execute([$userId, $month]);
$recent = $stmt->fetchAll();

// The goal to show: an unfinished one, nearest date first.
$stmt = $db->prepare('SELECT name, target_amount, saved_amount FROM savings_goals
                      WHERE user_id = ? AND saved_amount < target_amount
                      ORDER BY target_date IS NULL, target_date, id LIMIT 1');
$stmt->execute([$userId]);
$goal = $stmt->fetch();

$accountTypeLabels = ['mobile_money' => 'Mobile money', 'cash' => 'Cash', 'bank' => 'Bank', 'other' => 'Other'];

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Dashboard</h1>
    <nav class="month-pill" aria-label="Choose month">
        <a href="dashboard.php?month=<?= shift_month($month, -1) ?>" aria-label="Previous month">‹</a>
        <span><?= e(month_label($month)) ?></span>
        <a href="dashboard.php?month=<?= shift_month($month, 1) ?>" aria-label="Next month">›</a>
    </nav>
    <a class="btn" href="transactions.php">Add transaction</a>
</div>

<!-- 1. KPI tiles -->
<section class="kpis">
    <div class="tile">
        <p class="tile-title">Total balance</p>
        <p class="kpi-num num"><?= money($totalBalance) ?><small>KSh</small></p>
        <p class="kpi-note">Across <?= count($accounts) ?> account<?= count($accounts) === 1 ? '' : 's' ?></p>
    </div>
    <div class="tile">
        <p class="tile-title">Money in</p>
        <p class="kpi-num num"><?= money($moneyIn) ?><small>KSh</small></p>
        <p class="kpi-note"><?= $thisMonth['income_count'] ?> income entr<?= $thisMonth['income_count'] === 1 ? 'y' : 'ies' ?> in <?= $monthName ?></p>
    </div>
    <div class="tile">
        <p class="tile-title">Money out</p>
        <p class="kpi-num num"><?= money($moneyOut) ?><small>KSh</small></p>
        <p class="kpi-note"><?= $thisMonth['expense_count'] ?> expense<?= $thisMonth['expense_count'] === 1 ? '' : 's' ?> in <?= $monthName ?></p>
    </div>
    <div class="tile">
        <p class="tile-title"><?= $leftToSpend < 0 ? 'Overspent' : 'Left to spend' ?></p>
        <p class="kpi-num num <?= $leftToSpend < 0 ? 'over' : '' ?>"><?= money(abs($leftToSpend)) ?><small>KSh</small></p>
        <div class="thin-bar <?= $spentShare > 100 ? 'is-over' : '' ?>" aria-hidden="true"><span style="width: <?= min(100, round($spentShare, 1)) ?>%"></span></div>
        <p class="kpi-note"><?= $moneyIn > 0 ? round($spentShare) . "% of {$monthName}'s income spent" : "No income recorded in {$monthName}" ?></p>
    </div>
</section>

<!-- 2b. Spending by category: one bar split into each category's share -->
<section class="tile cat-split">
    <p class="tile-title">Where <?= $monthName ?>'s money went</p>
    <?php if (empty($byCategory)): ?>
        <p class="empty"><strong>No spending yet</strong>Nothing has been spent in <?= e(month_label($month)) ?>.</p>
    <?php else: ?>
        <!-- Each segment's width is its share of the month's spending. -->
        <div class="split-bar" aria-hidden="true">
            <?php foreach ($byCategory as $i => $category): ?>
                <span style="width: <?= round($category['spent'] / $moneyOut * 100, 2) ?>%; background: <?= $categoryColours[$i] ?>"></span>
            <?php endforeach; ?>
        </div>
        <ul class="split-legend">
            <?php foreach ($byCategory as $i => $category): ?>
                <li>
                    <i style="background: <?= $categoryColours[$i] ?>"></i>
                    <span class="split-name"><?= e($category['icon'] . ' ' . $category['name']) ?></span>
                    <span class="split-amount num"><?= money($category['spent']) ?> <small><?= round($category['spent'] / $moneyOut * 100) ?>%</small></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="dash-row dash-row-a">
    <!-- 2. Cash-flow chart -->
    <div class="tile">
        <p class="tile-title">Cash flow, last 6 months</p>
        <p class="legend"><span><i class="key-plum"></i>Money in</span><span><i class="key-lilac"></i>Money out</span></p>
        <svg class="chart" viewBox="0 0 560 230" role="img"
             aria-label="Money in and out for the six months up to <?= e(month_label($month)) ?>. This month: in <?= money($moneyIn) ?>, out <?= money($moneyOut) ?> KSh.">
            <!-- Scale lines: top and bottom are the scale's top value; the dark middle line is 0. -->
            <line class="grid" x1="44" y1="25" x2="550" y2="25" />
            <line class="grid" x1="44" y1="205" x2="550" y2="205" />
            <line class="zero" x1="44" y1="115" x2="550" y2="115" />
            <text x="38" y="29" text-anchor="end"><?= short_money($scaleTop) ?></text>
            <text x="38" y="119" text-anchor="end">0</text>
            <text x="38" y="209" text-anchor="end"><?= short_money($scaleTop) ?></text>

            <?php
            $slot = 0;
            foreach ($monthly as $m => $totals):
                $center = 89 + $slot * 84;        // six slots, 84 units apart
                $isChosen = $m === $month;        // the chosen month is drawn darker
                $inHeight  = bar_height($totals['income'], $scaleTop);
                $outHeight = bar_height($totals['expense'], $scaleTop);
                $slot++;
            ?>
                <!-- Each month is a link: click a bar to see that month. -->
                <a href="dashboard.php?month=<?= $m ?>" class="chart-month <?= $isChosen ? 'is-chosen' : '' ?>">
                    <title><?= e(month_label($m)) ?>: in <?= money($totals['income']) ?>, out <?= money($totals['expense']) ?> KSh</title>
                    <rect class="hit" x="<?= $center - 40 ?>" y="20" width="80" height="210" />
                    <rect class="bar-in"  x="<?= $center - 17 ?>" y="<?= 115 - $inHeight ?>" width="34" height="<?= $inHeight ?>" rx="3" />
                    <rect class="bar-out" x="<?= $center - 17 ?>" y="115" width="34" height="<?= $outHeight ?>" rx="3" />
                    <text class="month-name" x="<?= $center ?>" y="224" text-anchor="middle"><?= date('M', strtotime($m . '-01')) ?></text>
                    <?php if ($isChosen): ?>
                        <!-- Amounts on the chosen month only, kept inside the chart area. -->
                        <text class="bar-label" x="<?= $center ?>" y="<?= max(14, 115 - $inHeight - 7) ?>" text-anchor="middle">+<?= short_money($totals['income']) ?></text>
                        <text class="bar-label" x="<?= $center ?>" y="<?= min(200, 115 + $outHeight + 16) ?>" text-anchor="middle">−<?= short_money($totals['expense']) ?></text>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </svg>
    </div>

    <!-- 3. Spending vs budget -->
    <div class="tile">
        <p class="tile-title">Spending vs budget</p>
        <?php if (empty($budgets)): ?>
            <p class="empty"><strong>No budgets yet</strong><a href="budgets.php">Set a monthly limit</a> to see how your spending compares.</p>
        <?php else: ?>
            <ul class="bud-list">
                <?php foreach ($budgets as $budget):
                    $percent = $budget['spent'] / $budget['monthly_limit'] * 100;
                    $limitWidth = $budget['monthly_limit'] / $budgetScale * 100;
                    $spentWidth = min($budget['spent'], $budget['monthly_limit']) / $budgetScale * 100;
                    $overWidth  = max(0, $budget['spent'] - $budget['monthly_limit']) / $budgetScale * 100;
                ?>
                    <li class="bud" title="<?= money($budget['spent']) ?> of <?= money($budget['monthly_limit']) ?> KSh">
                        <span class="bud-name"><?= e($budget['icon'] . ' ' . $budget['name']) ?></span>
                        <!-- Lilac = the limit, plum = spent, rose = the part over the limit. -->
                        <span class="track" aria-hidden="true">
                            <i class="limit" style="width: <?= round($limitWidth, 1) ?>%"></i>
                            <i class="spent" style="width: <?= round($spentWidth, 1) ?>%"></i>
                            <?php if ($overWidth > 0): ?>
                                <i class="overrun" style="left: <?= round($limitWidth, 1) ?>%; width: <?= round($overWidth, 1) ?>%"></i>
                            <?php endif; ?>
                        </span>
                        <span class="pct num <?= $percent > 100 ? 'over' : '' ?>"><?= round($percent) ?>%</span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="legend"><span><i class="key-plum"></i>Spent</span><span><i class="key-lilac"></i>Budget</span><span><i class="key-rose"></i>Over</span></p>
        <?php endif; ?>
    </div>
</section>

<section class="dash-row dash-row-b">
    <!-- 4a. Recent transactions -->
    <div class="tile">
        <div class="tile-head">
            <p class="tile-title">Recent transactions</p>
            <a class="btn-ghost" href="transactions.php?month=<?= e($month) ?>">See all</a>
        </div>
        <?php if (empty($recent)): ?>
            <p class="empty"><strong>Nothing in <?= e(month_label($month)) ?> yet</strong><a href="transactions.php">Add a transaction</a> to get started.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date</th><th>Description</th><th class="hide-sm">Category</th><th>Account</th><th class="right">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $row): ?>
                        <tr>
                            <td class="num nowrap"><?= date('j M', strtotime($row['transaction_date'])) ?></td>
                            <td><?= e($row['description'] ?? $row['category_name']) ?></td>
                            <td class="muted hide-sm"><?= e($row['category_icon'] . ' ' . ($row['parent_name'] === null ? '' : $row['parent_name'] . ' › ') . $row['category_name']) ?></td>
                            <td><span class="chip"><?= e($row['account_icon'] . ' ' . $row['account_name']) ?></span></td>
                            <td class="right num nowrap <?= $row['type'] === 'income' ? 'in' : '' ?>"><?= $row['type'] === 'income' ? '+' : '−' ?><?= money($row['amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="stack">
        <!-- 4b. Savings goal pill -->
        <a class="goal-pill" href="goals.php">
            <?php if ($goal): ?>
                <?= progress_ring($goal['saved_amount'] / $goal['target_amount'] * 100, 72) ?>
                <span>
                    <span class="goal-pill-name"><?= e($goal['name']) ?></span>
                    <span class="goal-pill-num num"><?= money($goal['saved_amount']) ?> <small>of <?= money($goal['target_amount']) ?></small></span>
                </span>
            <?php else: ?>
                <?= progress_ring(0, 72) ?>
                <span>
                    <span class="goal-pill-name">Saving for something?</span>
                    <span class="goal-pill-num">Start a goal</span>
                </span>
            <?php endif; ?>
        </a>

        <!-- 4c. Accounts -->
        <div class="tile">
            <p class="tile-title">Accounts</p>
            <ul class="acct-list">
                <?php foreach ($accounts as $account): ?>
                    <li>
                        <span class="icon-circle" aria-hidden="true"><?= e($account['icon']) ?></span>
                        <span class="acct-list-name"><?= e($account['name']) ?><small><?= e($accountTypeLabels[$account['type']]) ?></small></span>
                        <span class="num <?= $account['balance'] < 0 ? 'over' : '' ?>"><?= money($account['balance']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="text-link" href="accounts.php">+ Add account</a>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
