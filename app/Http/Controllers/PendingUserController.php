<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Rules\EmailDomainValidator;
use Illuminate\Http\Request;
use Intervention\Validation\Rules\Iban;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Session;

class PendingUserController extends Controller
{

    private UserRepository $_userRepository;
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(UserRepository $userRepository)
    {
        $this->middleware('auth')->except('storePendingUser');
        $this->middleware('authorize:' . Config::get('constants.Administrator'))->except('storePendingUser');

        $this->_userRepository = $userRepository;
    }

    //pending users view
    public function indexPendingMembers()
    {
        $users = $this->_userRepository->getPendingUsers(array('id', 'firstname', 'lastname', 'email', 'preposition', 'kind_of_member'));

        return view('beheer.user.index_pending_users', compact('users'));
    }

    //store pending user
    public function storePendingUser(Request $request)
    {
        $this->validateInput($request);

        $this->_userRepository->createPendingUser($request->all());

        Session::flash("message", 'Your membership request is pending, we will get back to you as soon as possible');

        return redirect('/signup');
    }

    public function removeAsPendingMember(Request $request, User $user)
    {
        $user->removeAsPendingMember();

        return redirect('users/pending_members');
    }

    public function approveAsPendingMember(Request $request, User $user)
    {
        $user->approveAsPendingMember();

        return redirect('users/pending_members');
    }

    private function validateInput(Request $request)
    {
        // validate the IBAN as it will be stored: without spaces and in capitals
        if ($request->filled('IBAN')) {
            $request->merge(['IBAN' => User::normalizeIban($request->input('IBAN'))]);
        }

        $this->validate($request, [
            'email' => [
                'required',
                'email',
                'max:150',
                'unique:users',
                new EmailDomainValidator(),
            ],
            // firstname . ' ' .preposition . ' ' .  lastname must at maximum 100 characters long (for eboekhouden)
            'firstname' => 'required|max:45',
            'preposition' => 'max:18',
            'lastname' => 'required|max:45',
            // street . ' ' .houseNumber must at maximum 150 characters long (for eboekhouden)
            'street' => 'required|max:100',
            'houseNumber' => 'required|max:49',
            'city' => 'required|max:50',
            'zipcode' => 'required|max:50',
            'country' => 'required|max:50',
            'phonenumber' => 'required|max:50',
            'emergencyNumber' => 'required|max:255',
            'emergencyHouseNumber' => 'required|max:255',
            'emergencystreet' => 'required|max:255',
            'emergencycity' => 'required|max:255',
            'emergencyzipcode' => 'required|max:255',
            'emergencycountry' => 'required|max:255',
            'birthDay' => 'required|date',
            'IBAN' => ['required', 'max:50', new Iban()],
            'g-recaptcha-response' => 'required',
            'incasso' => 'required',
            'privacy_policy' => 'required',
            'termsconditions' => 'required',
        ]);
    }
}
