<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Repositories\ContentManagementRepository;
use Exception;

class PrivacyPolicyController extends Controller
{


    private $view = 'admin.privacyPolicy.';

    private ContentManagementRepository $contentMgmtRepo;

    public function __construct(ContentManagementRepository $contentMgmtRepo)
    {
        $this->contentMgmtRepo = $contentMgmtRepo;
    }

    public function index()
    {
        try {
            $contentType = 'app-policy';
            $select = ['id','company_id','description'];
            $with = ['company:name,id'];
            $privacyPolicy = $this->contentMgmtRepo->findPrivacyPolicyByContentType($contentType, $select,$with);
            if (!$privacyPolicy) {
                // App stores require a public policy URL even before HR adds one.
                return $this->defaultPolicy();
            }
            return view($this->view . 'index', compact('privacyPolicy'));
        } catch (Exception $exception) {
            abort(404, __('message.page_not_found'));
        }
    }

    private function defaultPolicy()
    {
        $company = Company::query()->orderBy('id')->first(['name', 'email']);

        return view($this->view . 'default', [
            'appName' => 'KY CHECKIN',
            'companyName' => $company?->name ?: config('app.name'),
            'contactEmail' => $company?->email ?: config('mail.from.address'),
            'updated' => '17 December 2026',
        ]);
    }

}
