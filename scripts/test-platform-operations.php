<?php
/** Isolated transaction boundary tests; never connects to the production database. */
namespace PharmaSure\Tenancy\Admin {
 class TenantAdmin { public static function platform_tenants(){return $GLOBALS['tenants'];} }
}
namespace PharmaSure\Core {
 class AuditLogger {public static function log($event){if($GLOBALS['audit_fail'])return false;return $GLOBALS['wpdb']->insert('wp_3_ps_audit_events',$event)?$GLOBALS['wpdb']->insert_id:false;}}
}
namespace {
 const ARRAY_A='ARRAY_A';const DAY_IN_SECONDS=86400;
 $authorized=true;$audit_fail=false;$blog=1;$cache_deleted=[];
 function is_multisite(){return true;}function is_super_admin(){return $GLOBALS['authorized'];}function current_user_can($cap){return $GLOBALS['authorized'];}
 function sanitize_textarea_field($value){return trim(strip_tags($value));}function get_current_user_id(){return 99;}
 function wp_json_encode($value){return json_encode($value);}function wp_salt($type){return 'test-only-signing-salt';}
 function current_time($format,$utc=false){return gmdate('Y-m-d H:i:s');}
 function switch_to_blog($id){$GLOBALS['blog']=$id;$GLOBALS['wpdb']->prefix='wp_'.$id.'_';}function restore_current_blog(){$GLOBALS['blog']=1;$GLOBALS['wpdb']->prefix='wp_';}
 function wp_cache_delete($key){$GLOBALS['cache_deleted'][]=$key;}
 class Database {
  public $prefix='wp_',$insert_id=0,$tables=[],$backup=null,$commits=0;
  function get_blog_prefix($id){return 'wp_'.$id.'_';}
  function prepare($sql,...$args){foreach($args as $arg){$sql=preg_replace('/%[ds]/',is_int($arg)?(string)$arg:"'".$arg."'",$sql,1);}return $sql;}
  function get_row($sql,$format){if(str_contains($sql,'ps_plans')){foreach($this->tables['wp_3_ps_plans']??[] as $plan){if(str_contains($sql,"plan_tier='".$plan['plan_tier']."'"))return $plan;}return null;}return $this->tables['wp_3_ps_licences'][0]??null;}
  function get_col($sql){return array_column($this->tables['wp_3_ps_licence_entitlements']??[],'entitlement_key');}
  function get_results($sql,$format){return array_map(static fn($r)=>array_intersect_key($r,array_flip(['quota_key','limit_value'])),$this->tables['wp_3_ps_licence_quotas']??[]);}
  function get_var($sql){if(str_contains($sql,'SELECT plan_tier')){foreach($this->tables['wp_3_ps_plans']??[] as $plan){if(str_contains($sql,'id='.$plan['id']))return $plan['plan_tier'];}return 'enterprise';}if(str_contains($sql,'SELECT status FROM'))return $this->tables['wp_3_ps_tenants'][0]['status']??'trial';if(str_contains($sql,'plans')){foreach($this->tables['wp_3_ps_plans']??[] as $plan){if(str_contains($sql,'id='.$plan['id'].' '))return $plan['is_active']?$plan['id']:null;}return str_contains($sql,'id=1 ')?1:null;}if(str_contains($sql,'tenants')||str_contains($sql,'products'))return 1;return null;}
  function query($sql){if($sql==='START TRANSACTION')$this->backup=unserialize(serialize($this->tables));if($sql==='ROLLBACK')$this->tables=$this->backup;if($sql==='COMMIT')++$this->commits;return 1;}
  function update($table,$data,$where){foreach($this->tables[$table] as &$row){if($row['id']===$where['id'])$row=array_merge($row,$data);}return 1;}
  function delete($table,$where){$this->tables[$table]=[];return 1;}
  function insert($table,$data){$this->insert_id=count($this->tables[$table]??[])+1;$data['id']=$this->insert_id;$this->tables[$table][]=$data;return 1;}
 }
 require dirname(__DIR__).'/wp-content/plugins/pharmasure-licensing/src/Services/EnterpriseTerms.php';
 require dirname(__DIR__).'/wp-content/plugins/pharmasure-licensing/src/Services/LicenseAdministration.php';
 require dirname(__DIR__).'/wp-content/plugins/pharmasure-tenancy/src/Services/PlatformHealth.php';
 use PharmaSure\Licensing\Services\LicenseAdministration;
 use PharmaSure\Tenancy\Services\PlatformHealth;
 $wpdb=new Database();$tenants=[['id'=>1,'site_id'=>3,'data_site_id'=>3,'status'=>'trial']];$service=new LicenseAdministration();$checks=0;
 function check($condition,$message){if(!$condition)throw new \RuntimeException($message);++$GLOBALS['checks'];echo "PASS: $message\n";}
 function denied($fn,$message){try{$fn();}catch(\RuntimeException $e){check(true,$message);return;}throw new \RuntimeException($message.' was permitted');}
 function reset_fixture(){global $wpdb,$audit_fail;$audit_fail=false;$wpdb->tables=['wp_3_ps_tenants'=>[['id'=>1,'status'=>'trial']],'wp_3_ps_licences'=>[['id'=>1,'tenant_id'=>1,'plan_id'=>1,'status'=>'trial','expires_at'=>gmdate('Y-m-d H:i:s',time()+86400),'grace_period_days'=>7]],'wp_3_ps_licence_entitlements'=>[['licence_id'=>1,'entitlement_key'=>'pos']],'wp_3_ps_licence_quotas'=>[['licence_id'=>1,'quota_key'=>'max_branches','limit_value'=>10]]];}
 reset_fixture();$input=['operation'=>'renew','expires_on'=>gmdate('Y-m-d',time()+40*86400),'grace_days'=>'7','reason'=>'Annual renewal received'];
 $preview=$service->preview('3:1',$input);check($wpdb->commits===0,'Preview performs no licence writes');
 $service->apply('3:1',$input,$preview['token']);
 check($wpdb->tables['wp_3_ps_licences'][0]['status']==='active','Renewal activates the licence');
 check($wpdb->tables['wp_3_ps_licences'][0]['expires_at']===$input['expires_on'].' 23:59:59','Expiry uses end of selected day in UTC');
 check(count($wpdb->tables['wp_3_ps_audit_events'])===1,'Change and audit both commit');
 check($wpdb->tables['wp_3_ps_audit_events'][0]['details']['reason']===$input['reason'],'Audit records the business reason');
 check($blog===1&&in_array('pharmasure_license_1',$cache_deleted,true),'Site context is restored and licence cache invalidated');
 denied(fn()=>$service->apply('3:1',$input,$preview['token']),'Confirmed preview cannot be replayed after renewal');
 reset_fixture();$preview=$service->preview('3:1',$input);$changed=$input;$changed['expires_on']=gmdate('Y-m-d',time()+80*86400);
 denied(fn()=>$service->apply('3:1',$changed,$preview['token']),'Changing expiry after preview is rejected');
 reset_fixture();$preview=$service->preview('3:1',$input);$wpdb->tables['wp_3_ps_licences'][0]['status']='suspended';
 denied(fn()=>$service->apply('3:1',$input,$preview['token']),'Concurrent licence changes invalidate the preview');
 reset_fixture();$preview=$service->preview('3:1',$input);$old=$wpdb->tables;$audit_fail=true;
 denied(fn()=>$service->apply('3:1',$input,$preview['token']),'Audit failure prevents a licence change');check($wpdb->tables===$old&&$blog===1,'Audit failure rolls back all licence data and restores context');
 reset_fixture();$authorized=false;denied(fn()=>$service->preview('3:1',$input),'Pharmacy staff cannot preview licence changes');$authorized=true;
 denied(fn()=>$service->preview('9:1',$input),'Unknown site cannot target a tenant with the same local ID');
 denied(fn()=>$service->preview('3:1',array_merge($input,['reason'=>'tiny'])),'A meaningful reason is required');
 denied(fn()=>$service->preview('3:1',array_merge($input,['expires_on'=>'2027-02-30'])),'Impossible calendar dates are rejected');
 denied(fn()=>$service->preview('3:1',array_merge($input,['grace_days'=>31])),'Excessive grace is rejected');
 $upgrade=array_merge($input,['operation'=>'upgrade','plan_id'=>1,'features'=>['inventory','pos']]);foreach(LicenseAdministration::QUOTAS as $quota)$upgrade['quota_'.$quota]=10;
 $preview=$service->preview('3:1',$upgrade);$service->apply('3:1',$upgrade,$preview['token']);
 check(count($wpdb->tables['wp_3_ps_licence_entitlements'])===2&&count($wpdb->tables['wp_3_ps_licence_quotas'])===9,'Package change replaces modules and all operational quotas');
 denied(fn()=>$service->preview('3:1',array_merge($upgrade,['features'=>['unknown']])),'Unknown modules are rejected');
 denied(fn()=>$service->preview('3:1',array_merge($upgrade,['plan_id'=>999])),'Plans outside the pharmacy catalogue are rejected');
 reset_fixture();$suspend=['operation'=>'suspend','reason'=>'Account review requested'];$preview=$service->preview('3:1',$suspend);$service->apply('3:1',$suspend,$preview['token']);check($wpdb->tables['wp_3_ps_licences'][0]['status']==='suspended','Suspension applies with an audited reason');
 $reactivate=array_merge($input,['operation'=>'reactivate']);$preview=$service->preview('3:1',$reactivate);$service->apply('3:1',$reactivate,$preview['token']);check($wpdb->tables['wp_3_ps_licences'][0]['status']==='active','Explicit reactivation restores a valid licence');
 reset_fixture();$wpdb->tables['wp_3_ps_licences'][0]['status']='revoked';$wpdb->tables['wp_3_ps_licences'][0]['revocation_reason']='Prior account review';$wpdb->tables['wp_3_ps_licences'][0]['revoked_at']=gmdate('Y-m-d H:i:s');$preview=$service->preview('3:1',$reactivate);$service->apply('3:1',$reactivate,$preview['token']);$event=$wpdb->tables['wp_3_ps_audit_events'][0];check($event['before_state']['licence']['revocation_reason']==='Prior account review'&&$event['after_state']['licence']['revocation_reason']===null,'Reactivation audit preserves the prior revocation reason before clearing it');
 reset_fixture();$wpdb->tables['wp_3_ps_licences']=[];$issue=array_merge($upgrade,['operation'=>'issue']);$preview=$service->preview('3:1',$issue);$service->apply('3:1',$issue,$preview['token']);check(count($wpdb->tables['wp_3_ps_licences'])===1,'Issuance creates the first licence with explicit grants');
 $health=['licence_status'=>'expired','site_id'=>3,'data_site_id'=>3,'signals_available'=>true,'onboarding'=>['Owner'=>true,'Stock'=>false],'last_activity'=>gmdate('Y-m-d H:i:s',time()-20*86400)];
 $actions=PlatformHealth::actions($health);check(count($actions)===3&&$actions[0]['priority']===1,'Expired access, onboarding gaps and inactivity generate actionable priorities');
 $health['licence_status']='active';$health['licence']['expires_at']=gmdate('Y-m-d H:i:s',time()+10*86400);$health['onboarding']=['Stock'=>true];$health['last_activity']=gmdate('Y-m-d H:i:s');check(PlatformHealth::actions($health)[0]['title']==='Renewal due within 30 days','Upcoming renewal is surfaced before expiry');
 foreach(\PharmaSure\Licensing\Services\EnterpriseTerms::TERMS as $code=>$term){
  reset_fixture();$enterprise=['operation'=>'enterprise','enterprise_term'=>$code,'grace_days'=>7,'reason'=>'Trial graduation approved'];$old=$wpdb->tables;
  $preview=$service->preview('3:1',$enterprise);check($wpdb->tables===$old,"$code preview creates no plan or licence writes");
  check($preview['proposal']['after']['features']===$preview['before']['features']&&$preview['proposal']['after']['quotas']===$preview['before']['quotas'],"$code preserves the agreed package");
  $service->apply('3:1',$enterprise,$preview['token']);check($wpdb->tables['wp_3_ps_plans'][0]['name']===$term['name']&&$wpdb->tables['wp_3_ps_licences'][0]['status']==='active',"$code graduation creates the selected paid plan");
  check($wpdb->tables['wp_3_ps_tenants'][0]['status']==='active'&&$wpdb->tables['wp_3_ps_audit_events'][0]['before_state']['tenant_status']==='trial'&&$wpdb->tables['wp_3_ps_audit_events'][0]['after_state']['tenant_status']==='active',"$code graduation updates and audits the pharmacy lifecycle");
  $preview=$service->preview('3:1',$enterprise);$service->apply('3:1',$enterprise,$preview['token']);check(count($wpdb->tables['wp_3_ps_plans'])===1,"$code renewal reuses the existing catalogue plan");
 }
 $period=\PharmaSure\Licensing\Services\EnterpriseTerms::period('enterprise_monthly',['status'=>'trial','expires_at'=>'2099-01-01 23:59:59'],strtotime('2028-01-31 12:00:00 UTC'));
 check($period['starts_on']==='2028-01-31'&&$period['expires_at']==='2028-02-28 23:59:59','Month-end graduation clamps to leap February without spilling into March');
 $period=\PharmaSure\Licensing\Services\EnterpriseTerms::period('enterprise_yearly',['status'=>'trial'],strtotime('2028-02-29 12:00:00 UTC'));
 check($period['expires_at']==='2029-02-27 23:59:59','Leap-day yearly term ends before the next clamped anniversary');
 $period=\PharmaSure\Licensing\Services\EnterpriseTerms::period('enterprise_quarterly',['status'=>'active','expires_at'=>'2027-01-31 23:59:59'],strtotime('2026-10-27 12:00:00 UTC'));
 check($period['starts_on']==='2027-02-01'&&$period['expires_at']==='2027-04-30 23:59:59','Quarterly renewal retains all remaining paid time');
 $period=\PharmaSure\Licensing\Services\EnterpriseTerms::period('enterprise_monthly',['status'=>'active','paid_enterprise'=>false,'expires_at'=>'2026-11-26 23:59:59'],strtotime('2026-10-27 12:00:00 UTC'));check($period['starts_on']==='2026-10-27'&&$period['expires_at']==='2026-11-26 23:59:59','A manually renewed trial graduates without adding a second term');
 reset_fixture();$enterprise=['operation'=>'enterprise','enterprise_term'=>'enterprise_yearly','grace_days'=>7,'reason'=>'Trial graduation approved'];$preview=$service->preview('3:1',$enterprise);$audit_fail=true;$old=$wpdb->tables;
 denied(fn()=>$service->apply('3:1',$enterprise,$preview['token']),'Failed audit rejects trial graduation');check($wpdb->tables===$old,'Failed graduation rolls back the new plan and licence together');$audit_fail=false;
 reset_fixture();$preview=$service->preview('3:1',$enterprise);$tampered=$enterprise;$tampered['enterprise_term']='enterprise_monthly';denied(fn()=>$service->apply('3:1',$tampered,$preview['token']),'Changing the Enterprise term after preview is rejected');
 denied(fn()=>$service->preview('3:1',array_merge($enterprise,['enterprise_term'=>'unsupported'])),'Unsupported Enterprise periods are rejected');
 reset_fixture();$wpdb->tables['wp_3_ps_plans']=[['id'=>2,'plan_tier'=>'enterprise_yearly','is_active'=>0]];denied(fn()=>$service->preview('3:1',$enterprise),'A disabled Enterprise term cannot be reissued through graduation');
 echo "$checks platform operations checks passed.\n";
}
