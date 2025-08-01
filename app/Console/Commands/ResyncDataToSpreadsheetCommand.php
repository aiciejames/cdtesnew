<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Comment;
use App\Models\Attachment;
use App\Models\ReleaseInfo;
use App\Models\Transaction;
use App\Models\TransactionLog;
use Illuminate\Console\Command;
use App\Services\GoogleSheetService;
use Carbon\Carbon;

class ResyncDataToSpreadsheetCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:resync-data-to-spreadsheet-command';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync reports with Google Spreadsheet';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $service = new GoogleSheetService();
        $spreadsheetData = $service->getSheetValues('Worksheet');


        $databaseData = $this->fetchData();

        foreach($databaseData as $item) {
            $newItem = array_values($item->toArray());

            $result = array_filter($spreadsheetData, function ($item) use($newItem) {
                return $item[0] == $newItem[0];
            });

            if(count($result) == 0) {
                try {
                    $service->appendRow('Worksheet', $newItem);

                    sleep(7);
                } catch (\Throwable $th) {
                    //throw $th;

                    info($th->getMessage());
                }
            }
        }
    }


    public function fetchData()
    {
        $query = $this->buildQuery();
        $transactions = $query->get();

        foreach ($transactions as $transaction) {
            $this->setCreatedBy($transaction);
            $this->setComments($transaction);
            $this->setTags($transaction);
            $this->setClaimedInfo($transaction);
            $this->setAttachments($transaction);

            unset($transaction->id);
        }

        return $transactions;
    }

    protected function buildQuery()
    {
        $query = Transaction::query()
            ->leftJoin('documents', 'documents.id', '=', 'transactions.document_id')
            ->leftJoin('institutions', 'institutions.id', '=', 'transactions.institution_id')
            ->leftJoin('status', 'status.id', '=', 'transactions.status_id')
            ->leftJoin('users', 'users.id', '=', 'transactions.assign_id')
            ->leftJoin('prioritizations', 'prioritizations.id', '=', 'transactions.priority_id')
            ->leftJoin('submission_types', 'submission_types.id', '=', 'transactions.submission_type_id')
            ->leftJoin('document_statuses', 'document_statuses.id', '=', 'transactions.document_status_id')
            ->select([
                'transactions.id',
                'transactions.control_id',
                'documents.name as document_name',
                'institutions.name as institution_name',
                'transactions.subject',
                'transactions.created_at as related_to',
                'prioritizations.name as priority_name',
                'submission_types.name as submission_type',
                'document_statuses.name as document_status',
                'status.name as status_name',
                'status.name as comments',
                'users.name as current_holder',
                'users.created_at as created_by',
                'transactions.created_at',
                'transactions.updated_at',
                'transactions.id as claimed_by',
                'transactions.id as claimed_on',
                'transactions.control_id as attachments',
            ]);

        // Apply filters
        foreach ([
            'document_id' => 'document_id',
            'current_holder_id' => 'assign_id',
            'priority_id' => 'priority_id',
            'action_id' => 'status_id',
            'submission_type_id' => 'submission_type_id',
            'document_status_id' => 'document_status_id'
        ] as $filterKey => $column) {
            if (!empty($this->filters["hidden_$filterKey"])) {
                $query->where("transactions.$column", intval($this->filters["hidden_$filterKey"]));
            }
        }

        // Date filtering
        $from = $this->filters['hidden_transaction_date_from'] ?? null;
        $to = $this->filters['hidden_transaction_date_to'] ?? null;


        $query->whereDate('transactions.created_at', Carbon::now()->setTimezone('Asia/Manila')->format('Y-m-d'));
        // if ($from && !$to) {
        // } elseif ($to && !$from) {
        //     $query->whereDate('transactions.created_at', $to);
        // } elseif ($from && $to) {
        //     $query->whereBetween('transactions.created_at', [$from, $to]);
        // }

        return $query;
    }

    protected function setCreatedBy(&$transaction)
    {
        $log = TransactionLog::where('transaction_id', $transaction->id)
            ->whereNull('current_holder')
            ->latest()
            ->first();

        $user = $log ? User::find($log->user_id) : null;
        $transaction->created_by = $user->name ?? '';
    }

    protected function setComments(&$transaction)
    {
        $comments = Comment::where('control_id', $transaction->control_id)
            ->leftJoin('users', 'users.id', '=', 'comments.user_id')
            ->select('comments.message', 'users.name as commentator')
            ->get();

        $transaction->comments = $comments->isEmpty()
            ? ''
            : $comments->map(function ($comment, $i) {
                return ($i + 1) . '. ' . $comment->message . ' by ' . $comment->commentator;
            })->implode(PHP_EOL);
    }

    protected function setTags(&$transaction)
    {
        $tags = $transaction->tags()->orderBy('name')->get();
        $transaction->related_to = $tags->pluck('name')->implode(', ');
    }

    protected function setClaimedInfo(&$transaction)
    {
        $claimed = ReleaseInfo::leftJoin('receivers', 'receivers.id', '=', 'release_infos.receiver_id')
            ->where('release_infos.transaction_id', $transaction->claimed_by)
            ->select('receivers.full_name', 'release_infos.created_at')
            ->first();

        $transaction->claimed_by = $claimed->full_name ?? '';
        $transaction->claimed_on = $claimed->created_at ?? '';
    }

    protected function setAttachments(&$transaction)
    {
        $files = Attachment::where('control_id', $transaction->attachments)->pluck('image_filename');
        $transaction->attachments = $files->map(function ($file) {
            return 'https://cdtes-api.chedroxi.com/storage/' . ltrim($file, '/');
        })->implode(PHP_EOL);
    }
}
