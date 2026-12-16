<?php

namespace App\Models;

use App\Models\ApplicationForm\ApplicationForm;
use App\Models\ApplicationForm\ApplicationResponse;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class AgendaItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'text',
        'shortDescription',
        'subscription_endDate',
        'startDate',
        'endDate',
        'image_url',
        'category',
        'climbing_activity',
    ];

    protected $casts = [
        'climbing_activity' => 'boolean',
        'published_at' => 'datetime',
    ];

    /**
     * Events the public can see: published, and the publish date has passed.
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('published_at', '<=', Carbon::now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at <= Carbon::now();
    }

    /**
     * The publish date as admins enter and read it: in Dutch time.
     */
    public function publishDate(): ?string
    {
        return $this->published_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i');
    }

    /**
     * Everyone sees a published event; event managers also see the hidden ones.
     */
    public function isVisibleTo(?User $user): bool
    {
        return $this->isPublished() || $user?->can('manage-events');
    }

    public function getApplicationForm(): HasOne
    {
        return $this->hasOne(ApplicationForm::class, 'id', "application_form_id");
    }

    public function agendaItemCategory()
    {
        return $this->hasOne(AgendaItemCategory::class, 'id', 'category')->withTrashed();
    }

    public function getCreatedBy()
    {
        return $this->hasOne(User::class, 'id', 'createdBy');
    }

    public function getImageUrl()
    {
        if ($this->image_url != "") {
            return Storage::disk('public')->url($this->image_url);
        } else {
            return "/img/default_agenda_item_cover.jpg";
        }
    }

    public function getApplicationFormResponses()
    {
        return $this->hasMany(ApplicationResponse::class, 'agenda_id');
    }

    public function canRegister()
    {
        if ($this->subscription_endDate < Carbon::now()) {
            return false;
        } else {
            return true;
        }
    }
}
