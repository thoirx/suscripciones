<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ValidationCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_locales_validate_real_forms_with_localized_labels(): void
    {
        foreach ([
            'es'=>['correo electrónico válida','intervalo de recurrencia debe ser como mínimo 1'],
            'en'=>['email address field must be a valid email address','recurrence interval field must be at least 1'],
        ] as $locale=>[$email,$interval]) {
            $this->post('/locale',['locale'=>$locale])->assertRedirect();
            $this->from('/register')->post('/register',[
                'name'=>'QA','email'=>'invalid-at-address','password'=>'synthetic-password','password_confirmation'=>'synthetic-password',
            ])->assertRedirect('/register')->assertSessionHasErrors('email');
            $this->get('/register')->assertSee($email)->assertDontSee('validation.email');

            $user = User::factory()->create();
            $user->forceFill(['status'=>'active','locale'=>$locale])->save();
            $this->actingAs($user)->withSession(['auth_version'=>0])->from('/subscriptions/create')->post('/subscriptions',[
                'name'=>'QA', 'expense_category_id'=>ExpenseCategory::value('id'), 'amount'=>'8', 'currency'=>'EUR',
                'start_date'=>'2030-01-01','anchor_date'=>'2030-01-01','frequency_interval'=>'0','frequency_unit'=>'month','auto_renew'=>'1',
            ])->assertRedirect('/subscriptions/create')->assertSessionHasErrors('frequency_interval');
            $this->get('/subscriptions/create')->assertSee($interval)->assertDontSee('validation.min.numeric')->assertSee('lang="'.$locale.'"',false);
            $this->post('/logout');
        }
    }

    public function test_framework_resolves_the_package_rule_catalog_in_both_languages(): void
    {
        $es=Arr::dot(require lang_path('es/validation.php'));
        $en=Arr::dot(require lang_path('en/validation.php'));
        $this->assertSame(array_keys($es),array_keys($en));
        foreach($es as $key=>$value){
            preg_match_all('/:[a-z_]+/i',$value,$esParams);
            preg_match_all('/:[a-z_]+/i',$en[$key],$enParams);
            $this->assertEqualsCanonicalizing($esParams[0],$enParams[0],$key);
        }

        $cases=[
            ['name',null,'required'],['name',3,'string'],['currency','XX','in:EUR,USD'],
            ['email','bad','email:rfc'],['password','mismatch','confirmed'],['expense_category_id',900000,'exists:expense_categories,id'],
            ['frequency_interval','abc','integer'],['auto_renew','maybe','boolean'],['confirmed','no','accepted'],
            ['permissions','bad','array'],['name','*','regex:/\A[a-z]+\z/'],['logo','not-file','file'],
            ['url','file:///test','url:http,https'],['timezone','Europe/Nowhere','timezone:all'],
            ['current_password','invalid','current_password'],['trial_end_date','tomorrow','date_format:Y-m-d'],
            ['anchor_date','2025-01-01','after:2025-02-01'],['anchor_date','2025-01-01','after_or_equal:2025-02-01'],
            ['end_date','2025-03-01','before:2025-02-01'],['end_date','2025-03-01','before_or_equal:2025-02-01'],
            ['resume_date',null,'required_if:action,resume'],['rank','user','prohibited_unless:action,rank'],
            ['frequency_interval',0,'numeric|min:1'],['frequency_interval',101,'numeric|between:1,100'],['name','large','string|max:1'],
        ];
        foreach (['es','en'] as $locale) {
            app()->setLocale($locale);
            foreach($cases as [$field,$input,$rules]){
                $message=Validator::make([$field=>$input,'action'=>'resume'],[$field=>$rules])->errors()->first($field);
                $this->assertNotEmpty($message,$locale.' '.$rules);
                $this->assertStringNotContainsString('validation.',$message);
                $this->assertStringNotContainsString('_',$message);
            }
        }
    }
}
