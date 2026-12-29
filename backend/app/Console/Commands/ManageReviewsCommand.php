<?php

namespace App\Console\Commands;

use App\Models\UserReview;
use App\Services\UserReviewService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ManageReviewsCommand extends Command
{
    protected $signature = 'ojt:reviews
        {--status= : Filter listed reviews by status (pending, approved, rejected)}
        {--approve= : Approve and publish the review with the given ID}
        {--reject= : Hide/reject the review with the given ID}
        {--delete= : Permanently delete the review with the given ID}';

    protected $description = 'List and moderate user reviews without an admin panel.';

    public function handle(UserReviewService $reviews): int
    {
        if ($approveId = $this->option('approve')) {
            return $this->moderateById($reviews, (int) $approveId, 'approve');
        }

        if ($rejectId = $this->option('reject')) {
            return $this->moderateById($reviews, (int) $rejectId, 'reject');
        }

        if ($deleteId = $this->option('delete')) {
            $review = UserReview::query()->find((int) $deleteId);
            if (! $review) {
                $this->error("Review #{$deleteId} not found.");

                return self::FAILURE;
            }
            $review->delete();
            $reviews->forgetPublicCache();
            $this->info("Review #{$deleteId} permanently deleted.");

            return self::SUCCESS;
        }

        $status = $this->option('status');
        $query = UserReview::query()->with('user:id,email')->orderByDesc('updated_at');
        if (is_string($status) && in_array($status, [UserReview::STATUS_PENDING, UserReview::STATUS_APPROVED, UserReview::STATUS_REJECTED], true)) {
            $query->where('status', $status);
        }

        $rows = $query->get();
        if ($rows->isEmpty()) {
            $this->info('No user reviews found.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Status', 'Rating', 'Display Name', 'Context', 'Author Email', 'Review', 'Updated'],
            $rows->map(fn (UserReview $review) => [
                $review->id,
                $review->status,
                $review->rating.'/5',
                $review->display_name,
                $review->display_context ?? '—',
                $review->user?->email ?? '—',
                Str::limit(($review->headline ? $review->headline.' — ' : '').$review->body, 72),
                $review->updated_at?->toDateTimeString() ?? '—',
            ])->all(),
        );

        return self::SUCCESS;
    }

    private function moderateById(UserReviewService $reviews, int $id, string $decision): int
    {
        $review = UserReview::query()->find($id);
        if (! $review) {
            $this->error("Review #{$id} not found.");

            return self::FAILURE;
        }

        $updated = $reviews->moderate($review, $decision);
        $this->info("Review #{$updated->id} ({$updated->display_name}, {$updated->rating}/5) marked as {$updated->status}.");

        return self::SUCCESS;
    }
}
