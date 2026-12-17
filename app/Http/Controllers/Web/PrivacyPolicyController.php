<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Repositories\ContentManagementRepository;
use Exception;
use Illuminate\Support\Carbon;

class PrivacyPolicyController extends Controller
{
    private string $view = 'admin.privacyPolicy.';

    private ContentManagementRepository $contentMgmtRepo;

    public function __construct(ContentManagementRepository $contentMgmtRepo)
    {
        $this->contentMgmtRepo = $contentMgmtRepo;
    }

    public function index()
    {
        try {
            $contentType = 'app-policy';
            $select = ['id', 'company_id', 'title', 'description', 'updated_at'];
            $with = ['company:id,name,email'];
            $privacyPolicy = $this->contentMgmtRepo->findPrivacyPolicyByContentType($contentType, $select, $with);

            if (! $privacyPolicy || ! $this->hasPolicyContent($privacyPolicy->description)) {
                // App stores require a public policy URL even before HR adds one.
                return $this->defaultPolicy();
            }

            $meta = $this->resolveMetadata($privacyPolicy->company, $privacyPolicy->updated_at);

            return view($this->view . 'index', array_merge($meta, [
                'privacyPolicy' => $privacyPolicy,
                'pageTitle' => trim((string) $privacyPolicy->title) !== '' ? $privacyPolicy->title : 'Privacy Policy',
            ]));
        } catch (Exception $exception) {
            abort(404, __('message.page_not_found'));
        }
    }

    private function defaultPolicy()
    {
        $company = Company::query()->orderBy('id')->first(['id', 'name', 'email']);

        return view($this->view . 'default', $this->resolveMetadata($company));
    }

    private function hasPolicyContent(?string $html): bool
    {
        $plain = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\x{00a0}/u', ' ', $plain) ?? '') !== '';
    }

    private function resolveMetadata(?Company $company, $updatedAt = null): array
    {
        $resolvedCompany = $company ?: Company::query()->orderBy('id')->first(['id', 'name', 'email']);
        $updated = $updatedAt
            ? Carbon::parse($updatedAt)->format('j F Y')
            : '17 December 2026';

        return [
            'appName' => 'KNEAYERNG (KY CHECKIN)',
            'companyName' => $resolvedCompany?->name ?: config('app.name', 'KNEAYERNG'),
            'contactEmail' => $resolvedCompany?->email ?: config('mail.from.address'),
            'updated' => $updated,
        ];
    }
}
