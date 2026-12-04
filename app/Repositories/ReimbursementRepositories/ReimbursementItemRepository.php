<?php

namespace App\Repositories\ReimbursementRepositories;

use App\Models\Reimbursement\Reimbursement;
use App\Models\Reimbursement\ReimbursementItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Repositories\IRepository;

class ReimbursementItemRepository implements IRepository
{
    public function create(array $data)
    {
        $reimbursementItem = new ReimbursementItem($data);
        $reimbursementItem->reimbursement_id = $data['reimbursement_id'];
        $reimbursementItem->save();

        return $reimbursementItem;
    }

    public function update($id, array $data)
    {
        $reimbursementItem = $this->find($id);
        $reimbursementItem->update($data);
        $reimbursementItem->save();

        return $reimbursementItem;
    }

    public function delete($id)
    {
        $reimbursementItem = $this->find($id);
        $reimbursementItem->delete();
    }

    public function find($id, $columns = array('*'))
    {
        return $this->findBy('id', $id, $columns);
    }

    public function findBy($field, $value, $columns = array('*'))
    {
        return ReimbursementItem::where($field, '=', $value)->first($columns);
    }

    public function all($columns = array('*'))
    {
        return ReimbursementItem::all();
    }
}
