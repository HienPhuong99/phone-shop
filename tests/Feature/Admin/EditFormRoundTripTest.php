<?php

namespace Tests\Feature\Admin;

use App\Models\Announcement;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Opening an edit form and saving it untouched must change nothing: a field
 * the form fails to fill in (a date, a tick box, a select) would otherwise
 * be quietly wiped the next time the admin fixes a typo.
 */
class EditFormRoundTripTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string|array<int, string>> the fields as the browser would send them */
    private function formFields(string $html, string $action): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($dom);
        // The delete button posts to the same address with _method=DELETE.
        $form = $xpath->query('//form[@action="'.$action.'"][not(.//input[@name="_method"][@value="DELETE"])]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $form, "no form posting to {$action}");

        // Built as the browser encodes it, so "faqs[0][question]" nests like it would.
        $pairs = [];
        $add = function (string $name, string $value) use (&$pairs) {
            $pairs[] = rawurlencode($name).'='.rawurlencode($value);
        };

        foreach ($xpath->query('.//input[@name] | .//textarea[@name] | .//select[@name]', $form) as $el) {
            $name = $el->getAttribute('name');
            $type = strtolower($el->getAttribute('type'));

            if ($el->hasAttribute('disabled') || $type === 'file' || $type === 'submit') {
                continue;
            }

            match (true) {
                $el->tagName === 'textarea' => $add($name, $el->textContent),
                $el->tagName === 'select' => $add($name, ($xpath->query('.//option[@selected]', $el)->item(0) ?? $xpath->query('.//option', $el)->item(0))?->getAttribute('value') ?? ''),
                in_array($type, ['checkbox', 'radio'], true) => $el->hasAttribute('checked') ? $add($name, $el->getAttribute('value') ?: 'on') : null,
                default => $add($name, $el->getAttribute('value')),
            };
        }

        parse_str(implode('&', $pairs), $fields);

        return $fields;
    }

    private function assertSavingUntouchedChangesNothing(User $admin, Model $model, string $editUrl, string $updateUrl): void
    {
        $model->refresh();
        $before = collect($model->fresh()->getAttributes())->except('updated_at')->all();
        $fields = $this->formFields($this->actingAs($admin)->get($editUrl)->assertOk()->getContent(), $updateUrl);

        $this->actingAs($admin)->post($updateUrl, $fields)->assertSessionHasNoErrors();

        $after = collect($model->fresh()->getAttributes())->except('updated_at')->all();
        $this->assertEquals($before, $after, $editUrl.' changed: '.json_encode(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)), JSON_UNESCAPED_UNICODE));
    }

    public function test_every_seeded_record_survives_an_untouched_save(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('is_admin', true)->firstOrFail();

        Coupon::create(['code' => 'TET2027', 'type' => 'fixed', 'value' => 500000, 'min_order_amount' => 15000000, 'max_uses' => 50, 'expires_at' => '2027-02-05 23:59:59', 'active' => true]);
        Coupon::create(['code' => 'GIAM5', 'type' => 'percent', 'value' => 5, 'active' => false]);
        Announcement::create(['title' => 'Sale Tết', 'message' => "Giảm 10%\nĐến hết tháng", 'cta_label' => 'Xem ngay', 'cta_url' => '/san-pham', 'starts_at' => '2027-01-20 08:30', 'ends_at' => '2027-02-05 21:00', 'active' => false]);

        $sets = [
            [Product::all(), 'admin.products'], [Post::all(), 'admin.posts'], [Brand::all(), 'admin.brands'],
            [Category::all(), 'admin.categories'], [ProductSeries::all(), 'admin.product-series'],
            [Coupon::all(), 'admin.coupons'], [Announcement::all(), 'admin.announcements'],
        ];

        foreach ($sets as [$models, $route]) {
            $this->assertNotEmpty($models, $route);

            foreach ($models as $model) {
                $this->assertSavingUntouchedChangesNothing($admin, $model, route("{$route}.edit", $model), route("{$route}.update", $model));
            }
        }

        // The product page also carries one form per version (price, stock...).
        foreach (ProductVariant::with('product')->get() as $variant) {
            $this->assertSavingUntouchedChangesNothing($admin, $variant, route('admin.products.edit', $variant->product), route('admin.products.variants.update', [$variant->product, $variant]));
        }
    }
}
