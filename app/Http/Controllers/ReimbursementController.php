<?php

namespace App\Http\Controllers;

use App\Models\Reimbursement\Reimbursement;
use App\Models\Reimbursement\ReimbursementItem;
use App\Models\Reimbursement\ReimbursementReceipt;
use App\Enums\ReimbursementStatus;
use App\Enums\ReimbursementType;
use Illuminate\Validation\Rule;
use App\Repositories\ReimbursementRepositories\ReimbursementRepository;
use App\Repositories\ReimbursementRepositories\ReimbursementItemRepository;
use App\Repositories\ReimbursementRepositories\ReimbursementReceiptRepository;
use App\Repositories\UserRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Intervention\Image\ImageManagerStatic as Image;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;

class ReimbursementController extends Controller
{
    private ReimbursementRepository $_reimbursementRepository;
    private ReimbursementItemRepository $_reimbursementItemRepository;
    private ReimbursementReceiptRepository $_reimbursementReceiptRepository;
    private UserRepository $_userRepository;

    public function __construct(
        ReimbursementRepository $reimbursementRepository, 
        ReimbursementItemRepository $reimbursementItemRepository, 
        ReimbursementReceiptRepository $reimbursementReceiptRepository, 
        UserRepository $userRepository
    ) {
        $this->middleware('auth');

        $this->_reimbursementRepository = $reimbursementRepository;
        $this->_reimbursementItemRepository = $reimbursementItemRepository;
        $this->_reimbursementReceiptRepository = $reimbursementReceiptRepository;
        $this->_userRepository = $userRepository;
    }

    public function index()
    {
        return view('beheer.reimbursement.index');
    }

    public function edit(Reimbursement $reimbursement)
    {
        return $this->renderCreateEditView($reimbursement, 'PATCH');
    }

    public function create()
    {
        return $this->renderCreateEditView(null, 'POST');
    }

    private function renderCreateEditView($reimbursement, $method)
    {
        $url = "/reimbursement" . ($reimbursement == null ? "" : "/" . $reimbursement->id);
        return view('beheer.reimbursement.create_edit', compact(['method','reimbursement', 'url']));
    }

    public function editItem(Reimbursement $reimbursement, ReimbursementItem $reimbursementItem)
    {
        return $this->renderCreateEditItemView($reimbursement, $reimbursementItem, 'PATCH');
    }

    public function createItem(Reimbursement $reimbursement)
    {
        return $this->renderCreateEditItemView($reimbursement, null, 'POST');
    }

    private function renderCreateEditItemView($reimbursement, $reimbursementItem, $method)
    {
        $users = [];
        foreach ($this->_userRepository->getCurrentUsers(array('id', 'firstname', 'preposition', 'lastname')) as $user) {
            $users[$user->id] = $user->getName();
        }
        asort($users);

        $url = "/reimbursement/". $reimbursement->id . "/item" . ($reimbursementItem == null ? "" : "/" . $reimbursementItem->id);
        return view('beheer.reimbursement.create_edit_item', compact(['method', 'reimbursement','reimbursementItem', 'url', 'users']));
    }

    public function store(Request $request)
    {
        $this->validateInput($request);
        $reimbursement = $this->_reimbursementRepository->create($request->all());
        Session::flash("message", 'Reimbursement added');
        return redirect('/reimbursement/'.$reimbursement->id);
    }

    public function storeItem(Request $request, Reimbursement $reimbursement)
    {
        $this->validateItem($request);
        $reimbursementItem = $this->_reimbursementItemRepository->create($request->all());
        Session::flash("message", 'Reimbursement added');
        return redirect('/reimbursement/'.$reimbursementItem->reimbursement_id);
    }

    public function show(Reimbursement $reimbursement)
    {
        return view('beheer.reimbursement.show', compact('reimbursement'));
    }
    
    public function update(Request $request, Reimbursement $reimbursement)
    {
        $this->validateInput($request);
        $this->_reimbursementRepository->update($reimbursement->id, $request->all());
        Session::flash("message", 'Reimbursement edited');
        return redirect('/reimbursement/'.$reimbursement->id);
    }

    public function updateItem(Request $request, Reimbursement $reimbursement, ReimbursementItem $reimbursementItem)
    {
        $this->validateItem($request);
        // $reimbursementItem = $this->_reimbursementItemRepository->find($reimbursementItem)->get();
        $this->_reimbursementItemRepository->update($reimbursementItem->id, $request->all());
        Session::flash("message", 'Reimbursement edited');
        return redirect('/reimbursement/'.$reimbursementItem->reimbursement_id);
    }
    
    public function accept(Reimbursement $reimbursement)
    {
        $reimbursement->status = ReimbursementStatus::ACCEPTED;
        $reimbursement->save();
        return redirect('/reimbursement/'.$reimbursement->id);
    }

    public function reject(Reimbursement $reimbursement)
    {
        $reimbursement->status = ReimbursementStatus::REJECTED;
        $reimbursement->save();
        return redirect('/reimbursement/'.$reimbursement->id);
    }

    public function submit(Reimbursement $reimbursement)
    {
        $reimbursement->status = ReimbursementStatus::PENDING;
        $reimbursement->save();
        return redirect('/reimbursement/'.$reimbursement->id);
    }
    
    public function revise(Reimbursement $reimbursement)
    {
        $reimbursement->status = ReimbursementStatus::DRAFT;
        $reimbursement->save();
        return redirect('/reimbursement/'.$reimbursement->id);
    }
        
    public function destroy(Reimbursement $reimbursement)
    {
        if (Auth::user()->hasRole(Config::get('constants.Administrator')) 
            || $reimbursement->status == ReimbursementStatus::DRAFT
            || $reimbursement->status == ReimbursementStatus::REJECTED
        ) {
            $this->_reimbursementRepository->delete($reimbursement->id);
            Session::flash("message", 'Reimbursement removed');
        }
        return redirect('/reimbursement');
    }
    
    public function destroyReceipt(ReimbursementReceipt $receipt)
    {
        $reimbursement = $receipt->getReimbursement;
        if (Auth::user()->hasRole(Config::get('constants.Administrator')) 
            || $reimbursement->status == ReimbursementStatus::DRAFT
            || $reimbursement->status == ReimbursementStatus::REJECTED
        ) {
            $this->_reimbursementReceiptRepository->delete($receipt->id);
            Session::flash("message", 'Receipt removed');
        }
        return redirect('/reimbursement/' . $reimbursement->id);
    }
    
    public function createReceipt(Request $request, Reimbursement $reimbursement)
    {
        $this->validateReceipts($request);

        if($request->hasFile('image_url')){
            foreach ($request->file('image_url') as $image) {
                \Log::info($request);
                \Log::info($image);
                
                $receipt = new ReimbursementReceipt();
                $receipt->image_url = "";
                $receipt->reimbursement_id = $reimbursement->id;
                $receipt->save();

                $name = $reimbursement->id . '-receipt-' . $receipt->id . '.' . $image->extension();
                $image->storeAs('reimbursement_receipt', $name, 'public');
                $receipt->image_url = 'reimbursement_receipt/' . $name;
                $receipt->save();

                $img_path = "../storage/app/public/" . $receipt->image_url;

                Image::make($img_path)->resize(600, 600, function ($constraint) {
                    $constraint->aspectRatio();
                    $constraint->upsize();
                })->save($img_path);
            }   
            Session::flash("message", 'Receipts successfully uploaded');
            return redirect('/reimbursement/' . $reimbursement->id)->with('success', 'Receipts added');
        } else {
            Session::flash("error", 'Receipt failed to upload');
            return redirect('/reimbursement/' . $reimbursement->id)->with('success', 'Receipts not');
        }
    }

    private function validateInput(Request $request)
    {
        $this->validate($request, [
            'title' => 'required|max:255',
            'text' => 'required',
            'type' => [
                Rule::enum(ReimbursementType::class),
                'required',
                'max:255',
            ]
        ]);
    }

    private function validateItem(Request $request)
    {
        $this->validate($request, [
            'item' => 'required|max:255',
            'amount' => 'required|numeric',
            'paidBy' => 'required|integer',
            'esacpas' => 'boolean'
        ]);
    }

    private function validateReceipts(Request $request)
    {
        $this->validate($request, [
            'image_url' => ['required','array'],
            'image.*' => 'required|mimes:jpeg,png,jpg',
        ]);
    }
}
