<?php
// Categories every new user starts with.
// At sign-up these are copied into the categories table for that
// user, so each user owns their copy and can rename, re-icon or
// delete it. Sub-categories ("subs") take their parent's type.
return [
    ['name' => 'Allowance',       'type' => 'income',  'icon' => '💵', 'subs' => []],
    ['name' => 'Part-time Job',   'type' => 'income',  'icon' => '💼', 'subs' => []],
    ['name' => 'Scholarship',     'type' => 'income',  'icon' => '🎓', 'subs' => []],
    ['name' => 'Other Income',    'type' => 'income',  'icon' => '➕', 'subs' => []],
    ['name' => 'Food',            'type' => 'expense', 'icon' => '🍔', 'subs' => [
        ['name' => 'Groceries',  'icon' => '🛒'],
        ['name' => 'Eating Out', 'icon' => '🍕'],
    ]],
    ['name' => 'Rent',            'type' => 'expense', 'icon' => '🏠', 'subs' => []],
    ['name' => 'Transport',       'type' => 'expense', 'icon' => '🚌', 'subs' => [
        ['name' => 'Matatu',     'icon' => '🚐'],
        ['name' => 'Boda Boda',  'icon' => '🏍️'],
    ]],
    ['name' => 'School Supplies', 'type' => 'expense', 'icon' => '📚', 'subs' => []],
    ['name' => 'Airtime & Data',  'type' => 'expense', 'icon' => '📱', 'subs' => []],
    ['name' => 'Entertainment',   'type' => 'expense', 'icon' => '🎬', 'subs' => []],
    ['name' => 'Health',          'type' => 'expense', 'icon' => '💊', 'subs' => []],
    ['name' => 'Other Expense',   'type' => 'expense', 'icon' => '🧾', 'subs' => []],
];
