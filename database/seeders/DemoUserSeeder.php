<?php

namespace Database\Seeders;

use App\Enums\TaskStatus;
use App\Models\AppNotification;
use App\Models\FinanceCategory;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\Transaction;
use App\Models\TransactionImport;
use App\Models\User;
use App\Models\UserSetting;
use App\Models\Wallet;
use App\Services\Finance\LedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $user = User::query()->updateOrCreate(
                ['email' => 'azka@demo.test'],
                [
                    'name' => 'Azka Demo',
                    'password' => 'password',
                    'time_zone' => 'Asia/Jakarta',
                    'email_verified_at' => now(),
                ],
            );

            $taskCategory = TaskCategory::query()->firstOrCreate(
                ['user_id' => $user->id, 'name' => 'Pribadi'],
                ['icon' => 'person', 'orders' => 1],
            );

            foreach ([
                ['title' => 'Rencanakan prioritas minggu ini', 'status' => TaskStatus::Completed, 'priority' => 'high', 'due_at' => now()->setTime(9, 0)],
                ['title' => 'Selesaikan rancangan proyek', 'status' => TaskStatus::InProgress, 'priority' => 'urgent', 'due_at' => now()->setTime(15, 0)],
                ['title' => 'Belanja kebutuhan rumah', 'status' => TaskStatus::Pending, 'priority' => 'normal', 'due_at' => now()->addDay()->setTime(10, 0)],
            ] as $task) {
                Task::query()->firstOrCreate(
                    ['user_id' => $user->id, 'title' => $task['title']],
                    [
                        'task_category_id' => $taskCategory->id,
                        'status' => $task['status'],
                        'priority' => $task['priority'],
                        'due_at' => $task['due_at'],
                        'completed_at' => $task['status'] === TaskStatus::Completed ? now() : null,
                    ],
                );
            }

            $wallet = Wallet::query()->firstOrCreate(
                ['user_id' => $user->id, 'name' => 'Dompet Utama'],
                [
                    'type' => 'cash',
                    'currency' => 'IDR',
                    'beginning_balance' => '2500000.00',
                    'current_balance' => '2500000.00',
                    'active' => true,
                ],
            );

            $expenseCategory = FinanceCategory::query()->firstOrCreate(
                ['user_id' => $user->id, 'name' => 'Makanan', 'type' => 'expense'],
                ['icon' => 'restaurant', 'active' => true],
            );
            $incomeCategory = FinanceCategory::query()->firstOrCreate(
                ['user_id' => $user->id, 'name' => 'Gaji', 'type' => 'income'],
                ['icon' => 'payments', 'active' => true],
            );

            $transactions = [
                ['key' => 'demo-income-monthly', 'category' => $incomeCategory, 'type' => 'income', 'amount' => '5000000.00', 'merchant' => 'Pemasukan bulanan', 'at' => now()->startOfMonth()->setTime(9, 0)],
                ['key' => 'demo-expense-lunch', 'category' => $expenseCategory, 'type' => 'expense', 'amount' => '45000.00', 'merchant' => 'Makan siang', 'at' => now()->setTime(12, 30)],
            ];

            $ledger = app(LedgerService::class);
            foreach ($transactions as $data) {
                $transaction = Transaction::query()->firstOrCreate(
                    ['user_id' => $user->id, 'idempotency_key' => $data['key']],
                    [
                        'finance_category_id' => $data['category']->id,
                        'wallet_id' => $wallet->id,
                        'transaction_type' => $data['type'],
                        'status' => 'confirmed',
                        'amount' => $data['amount'],
                        'currency' => 'IDR',
                        'merchant' => $data['merchant'],
                        'transaction_at' => $data['at'],
                        'source' => 'manual',
                    ],
                );

                if ($transaction->wasRecentlyCreated) {
                    $ledger->apply($transaction);
                }
            }

            TransactionImport::query()->firstOrCreate(
                ['user_id' => $user->id, 'idempotency_key' => 'demo-import-review-001'],
                [
                    'source_type' => 'manual',
                    'parsed_amount' => '32500.00',
                    'parsed_currency' => 'IDR',
                    'parsed_merchant' => 'Kedai Kopi',
                    'parsed_transaction_at' => now()->subHour(),
                    'imported_at' => now(),
                    'status' => 'pending',
                    'confidence' => '0.95',
                    'metadata' => ['seeded' => true],
                ],
            );

            UserSetting::query()->firstOrCreate(['user_id' => $user->id]);
            AppNotification::query()->firstOrCreate(
                ['user_id' => $user->id, 'dedupe_key' => 'demo-welcome'],
                [
                    'kind' => 'system',
                    'title' => 'Selamat datang di LIFETRACK',
                    'body' => 'Data demo siap untuk dicoba.',
                    'meta' => ['seeded' => true],
                ],
            );
        });
    }
}
