<?php

namespace App\Jobs;

use App\Models\Contact;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class AssignTagsToContacts implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, int>  $tagIds
     */
    public function __construct(
        public array $tagIds,
        public string $search = '',
        public ?int $tagFilter = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $query = Contact::query()
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $q->where('display_name', 'like', '%'.$this->search.'%')
                    ->orWhere('phone_number', 'like', '%'.$this->search.'%')
                    ->orWhere('profile_name', 'like', '%'.$this->search.'%');
            }))
            ->when($this->tagFilter, fn ($q) => $q->whereHas('tags', fn ($q) => $q->where('tags.id', $this->tagFilter)));

        $query->select('contacts.id')->chunkById(500, function ($contacts) {
            $rows = [];

            foreach ($contacts as $contact) {
                foreach ($this->tagIds as $tagId) {
                    $rows[] = [
                        'contact_id' => $contact->id,
                        'tag_id' => $tagId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            DB::table('contact_tag')->insertOrIgnore($rows);
        });
    }
}
