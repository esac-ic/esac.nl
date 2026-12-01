<?php

namespace App\Repositories;

use App\Models\UserEventLogEntry;
use BadMethodCallException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class UserEventLogEntryRepository implements IRepository
{
    public const DETAILS_MAX = 255;

    /**
     * Create log entry.
     *
     * @param array $data array with the keys 'event_type', 'event_details' and 'user_id'
     */
    public function create(array $data): UserEventLogEntry
    {
        $validated = \Validator::make($data, [
            'event_type' => ['required', 'string'],
            'event_details' => ['required', 'string'],
            'user_id' => ['nullable', 'integer'],
        ])->validate();

        $logEntry = new UserEventLogEntry();

        if ($validated['user_id'])
            $logEntry->user()->associate($validated['user_id']);
        $logEntry->event_type = $validated['event_type'];
        // the column is a varchar(255): a longer text would make the insert fail, and with it what was being logged
        $logEntry->event_details = Str::limit($validated['event_details'], self::DETAILS_MAX - 1, '…');
        $logEntry->save();
        return $logEntry;
    }

    /**
     * Not implemented, logs should not be able to change after creation
     */
    public function update($id, array $data)
    {
        throw new BadMethodCallException('Not implemented');
    }

    /**
     * NOT implemented, we don't want to delete logs, so this method is not available.
     * @deprecated
     */
    public function delete($id)
    {
        throw new BadMethodCallException('Not implemented');
    }

    public function find($id, $columns = array('*'))
    {
        return $this->findBy('id', $id, $columns);
    }

    public function findBy($field, $value, $columns = array('*'))
    {
        return UserEventLogEntry::query()->where($field, '=', $value)->first($columns);
    }

    public function all($columns = array('*'))
    {
        return UserEventLogEntry::all($columns);
    }

    /**
     * Find all user event logs that fulfill certain criteria
     *
     * @param array|null $eventTypes the selected event types to be filtered on
     * @param \Carbon\Carbon $startDate start datetime of the selection
     * @param \Carbon\Carbon $endDate end datetime of the selection
     *
     * @return Builder[]|\Illuminate\Database\Eloquent\Collection
     */
    public function findLogs(array|null $eventTypes, \Carbon\Carbon $startDate, \Carbon\Carbon $endDate)
    {
        $query = UserEventLogEntry::query()
            ->whereBetween('created_at', array($startDate, $endDate));

        if ($eventTypes != null) {
            $query = $query->whereIn('event_type', $eventTypes);
        }


        return $query->get()->makeHidden(['updated_at']);
    }
}
