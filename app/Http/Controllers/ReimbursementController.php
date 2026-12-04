<?php

namespace App\Http\Controllers;

use App\Models\Reimbursement\Reimbursement;
use App\Models\Reimbursement\ReimbursementReceipt;
use App\Enums\ReimbursementStatus;
use App\Enums\ReimbursementType;
use Illuminate\Validation\Rule;
use App\Repositories\ReimbursementRepositories\ReimbursementRepository;
use App\Repositories\ReimbursementRepositories\ReimbursementReceiptRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Intervention\Image\ImageManagerStatic as Image;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;

class ReimbursementController extends Controller
{
    private ReimbursementRepository $_reimbursementRepository;
    private ReimbursementReceiptRepository $_reimbursementReceiptRepository;

    public function __construct(ReimbursementRepository $reimbursementRepository, ReimbursementReceiptRepository $reimbursementReceiptRepository) {
        $this->middleware('auth');

        $this->_reimbursementRepository = $reimbursementRepository;
        $this->_reimbursementReceiptRepository = $reimbursementReceiptRepository;
    }

    public function index()
    {
        return view('beheer.reimbursement.index');
    }

    public function create(Reimbursement $reimbursement)
    {
        return $this->renderCreateEditView(null, 'POST');
    }

    private function renderCreateEditView($reimbursement, $method)
    {
        $url = "/reimbursement" . ($reimbursement == null ? "" : "/" . $reimbursement->id);
        return view('beheer.reimbursement.create_edit', compact(['method','reimbursement', 'url']));
    }

    public function store(Request $request)
    {
        $this->validateInput($request);
        $reimbursement = $this->_reimbursementRepository->create($request->all());
        Session::flash("message", 'Reimbursement added');
        return redirect('/reimbursement/'.$reimbursement->id);
    }

    public function show(Reimbursement $reimbursement)
    {
        return view('beheer.reimbursement.show', compact('reimbursement'));
    }

    public function edit(Reimbursement $reimbursement)
    {
        return $this->renderCreateEditView($reimbursement, 'PATCH');
    }
    
    public function update(Request $request, Reimbursement $reimbursement)
    {
        $this->validateInput($request);
        $this->_reimbursementRepository->update($reimbursement->id, $request->all());
        Session::flash("message", 'Reimbursement edited');
        return redirect('/reimbursement/'.$reimbursement->id);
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

    private function validateReceipts(Request $request)
    {
        $this->validate($request, [
            'image_url' => ['required','array'],
            'image.*' => 'required|mimes:jpeg,png,jpg',
        ]);
    }
}
