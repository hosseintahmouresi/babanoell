<?php
declare(strict_types=1);
// Included only by the owned seven-service acceptance runtime after real role logins.
$r=roleCall('partners','/api/v1/cooperation/form','applicant');roleStatus($r,200,'applicant reads authoritative form definition');$form=$r['json']['data']['form'];roleCheck(count($form['catalog'])===30,'owner publishes all reference fields');
foreach(['applicant','operations_expert']as$role)roleCheck(roleCall('partners','/api/v1/cooperation/form',$role,'POST',['expected_revision'=>1])['status']===403,$role.' cannot publish site-wide form settings');
$config=['expected_revision'=>$form['revision'],'options'=>['activity_field_options'=>['قدیمی','جدید'],'how_heard_options'=>['دوستان','جستجو']],'fields'=>['mobile_number'=>['visible'=>true,'required'=>true],'how_heard'=>['visible'=>true,'required'=>true],'website'=>['visible'=>false,'required'=>false],'national_card'=>['visible'=>true,'required'=>true],'business_license'=>['visible'=>false,'required'=>false]]];
$r=roleCall('partners','/api/v1/cooperation/form','super_admin','POST',$config);roleStatus($r,200,'admin publishes new form through actual owner');$revision=$r['json']['data']['form']['revision'];roleCheck($revision===2,'published revision is monotonic');
roleCheck(roleCall('partners','/api/v1/cooperation/form','super_admin','POST',$config)['status']===409,'stale admin revision cannot overwrite another publish');
$payload=['request_type'=>'individual','form_revision'=>$revision,'data'=>['store_owner_name'=>'Synthetic cooperation owner','store_name'=>'Synthetic shop','mobile_number'=>'09120000103','activity_field'=>'قدیمی','how_heard'=>'دوستان','website'=>'https://hidden.invalid','_form'=>['revision'=>999]]];
$bad=$payload;unset($bad['data']['mobile_number']);$r=roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$bad,'coop-invalid-mobile');roleCheck($r['status']===422&&isset($r['json']['error']['details']['fields']['mobile_number']),'direct API enforces required field with inline-error metadata');
$bad=$payload;$bad['form_revision']=999;roleCheck(roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$bad,'coop-stale-form')['status']===409,'stale creation form cannot silently use changed policy');
$payload['applicant_user_id']=$accounts['other_acceptor']['id'];$r=roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$payload,'coop-main');roleStatus($r,201,'individual request is created with frozen policy');$id=$r['json']['data']['request']['id'];$stored=$r['json']['data']['request'];
roleCheck($stored['applicant_user_id']===$accounts['applicant']['id'],'API binds applicant instead of accepting forged owner');
roleCheck(($stored['data']['_form']['revision']??null)===2&&!isset($stored['data']['website']),'server snapshot wins and hidden data is ignored');
roleCheck(($stored['data']['full_name']??null)==='Synthetic cooperation owner','contract and merchant compatibility name is retained');
$retry=roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$payload,'coop-main');roleCheck(($retry['json']['data']['request']['id']??null)===$id,'profile retry returns same actual record');
$bad=$payload;$bad['data']['store_owner_name']='Different';roleCheck(roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$bad,'coop-main')['status']===409,'same key with different profile is rejected');
roleCheck(roleCall('partners','/api/v1/cooperation/requests/'.$id,'other_acceptor')['status']===403,'unrelated actor cannot read cooperation request');
$r=roleCall('partners','/api/v1/cooperation/form','super_admin','POST',['expected_revision'=>2,'options'=>['activity_field_options'=>['جدید']],'fields'=>['how_heard'=>['visible'=>false,'required'=>false],'national_card'=>['visible'=>false,'required'=>false]]]);roleStatus($r,200,'admin retires option and fields for future requests');
$r=roleCall('partners','/api/v1/cooperation/requests/'.$id,'applicant');roleCheck(($r['json']['data']['request']['data']['activity_field']??null)==='قدیمی'&&($r['json']['data']['request']['data']['how_heard']??null)==='دوستان','old values survive option removal and field hiding');
$r=roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$payload,'coop-main');roleCheck(($r['json']['data']['request']['id']??null)===$id,'original retry survives later policy change');
$next=$payload;$next['form_revision']=3;roleCheck(roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$next,'coop-retired-option')['status']===422,'retired option is rejected for a new request');
$next['data']['activity_field']='جدید';$r=roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$next,'coop-new');roleStatus($r,201,'new request uses new revision');$newId=$r['json']['data']['request']['id'];roleCheck(!isset($r['json']['data']['request']['data']['how_heard']),'new hidden field cannot be injected');
$fixture=$temporary.'/cooperation-proof.png';file_put_contents($fixture,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zl1sAAAAASUVORK5CYII='));
roleCheck(roleUpload($newId,'applicant',$fixture,'cooperation_request','cooperation_identity')['status']===422,'hidden document is blocked by actual Documents before file IO');
$r=roleCall('documents','/api/v1/entities/cooperation_request/'.$id.'/completion','applicant');roleCheck($r['status']===200&&!$r['json']['data']['complete']&&$r['json']['data']['required_count']===1,'old frozen required document remains mandatory');
roleCheck(roleCall('partners','/api/v1/cooperation/requests/'.$id.'/transition','operations_expert','POST',['status'=>'under_review'])['status']===422,'missing uploaded evidence blocks review transition');
roleCheck(roleUpload($id,'other_acceptor',$fixture,'cooperation_request','cooperation_identity')['status']===403,'unrelated actor cannot upload evidence');
$r=roleUpload($id,'applicant',$fixture,'cooperation_request','cooperation_identity');roleStatus($r,201,'applicant uploads actual private cooperation evidence');$doc=$r['json']['data']['document']['id'];
$r=roleCall('partners','/api/v1/cooperation/requests/'.$id.'/transition','operations_expert','POST',['status'=>'under_review']);roleStatus($r,200,'uploaded required proof enables review');
roleCheck(roleCall('partners','/api/v1/cooperation/requests/'.$id.'/transition','operations_expert','POST',['status'=>'approved'])['status']===422,'unapproved document cannot pass final approval');
$configPath=$temporary.'/domains/partners.noeel.ir/public_html/config/local.env.php';$original=file_get_contents($configPath);$env=require$configPath;$env['PARTNERS_DOCUMENTS_BASE_URL']='http://127.0.0.1:1';
try{file_put_contents($configPath,'<?php return '.var_export($env,true).';');$r=roleCall('partners','/api/v1/cooperation/requests/'.$id.'/transition','operations_expert','POST',['status'=>'approved']);roleCheck($r['status']===503,'owner outage is unknown rather than successful or incomplete proof');}finally{file_put_contents($configPath,$original);}
roleCheck(roleCall('documents','/api/v1/files/'.$doc.'/review','applicant','POST',['status'=>'approved'])['status']===403,'applicant cannot approve own evidence');
$r=roleCall('documents','/api/v1/files/'.$doc.'/review','operations_expert','POST',['status'=>'approved']);roleStatus($r,200,'operations approves actual document');
$r=roleCall('partners','/api/v1/cooperation/requests/'.$id.'/transition','operations_expert','POST',['status'=>'approved']);roleStatus($r,200,'actual reviewed proof permits cooperation approval');roleCheck(($r['json']['data']['request']['status']??null)==='approved','approved state persists in Partners');
// Browser-facing front controller runs with separate actual Identity sessions.
$revisionForPanel=3;
foreach(['super_admin','applicant','operations_expert']as$role){
    $cookie=$temporary.'/http-cookies.txt';if(is_file($cookie))unlink($cookie);$r=$cluster->request('panel','/login');preg_match('/name="_csrf" value="([^"]+)"/',$r['body'],$csrf);roleRequire(isset($csrf[1]),'Missing Panel CSRF');
    $r=$cluster->request('panel','/login','POST',['_csrf'=>$csrf[1],'identifier'=>$accounts[$role]['mobile'],'password'=>$accounts[$role]['password']],[],true);roleCheck(in_array($r['status'],[302,303],true),'Panel login for cooperation '.$role);
    $r=$cluster->request('panel','/partners/cooperation/form-settings');
    if($role==='super_admin'){
        roleCheck($r['status']===200&&substr_count($r['body'],'name="modes[')===30,'admin editor renders all thirty modes');preg_match('/name="_csrf" value="([^"]+)"/',$r['body'],$csrf);
        $active=roleCall('partners','/api/v1/cooperation/form')['json']['data']['form'];$modes=[];foreach($active['fields']as$k=>$f)$modes[$k]=!$f['visible']?'hidden':($f['required']?'required':'optional');
        $r=$cluster->request('panel','/partners/cooperation/form-settings','POST',['_csrf'=>$csrf[1],'expected_revision'=>$active['revision'],'modes'=>$modes,'options'=>$active['options']],[],true);roleCheck(in_array($r['status'],[302,303],true),'real Panel settings form saves through authoritative API');
        $revisionForPanel=roleCall('partners','/api/v1/cooperation/form')['json']['data']['form']['revision'];roleCheck($revisionForPanel===4,'Panel save publishes exactly one next revision');
    }else roleCheck(in_array($r['status'],[403,404],true),'non-admin cannot open form policy editor');
    if($role==='applicant'){
        $detail=$cluster->request('panel','/partners/cooperation/'.$id);roleCheck($detail['status']===200&&str_contains($detail['body'],'قدیمی')&&str_contains($detail['body'],'دوستان'),'historical values remain readable in actual Panel detail');
        roleCheck(!str_contains($detail['body'],'value="cooperation_license"'),'hidden historical document type is not offered for upload');
        $r=$cluster->request('panel','/partners/cooperation/new?request_type=legal');roleCheck($r['status']===200&&str_contains($r['body'],'name="company_name"')&&!str_contains($r['body'],'name="store_owner_name"'),'legal form is rendered from authoritative scope');
        $r=$cluster->request('panel','/partners/cooperation/new?request_type=individual');roleCheck($r['status']===200&&str_contains($r['body'],'name="store_owner_name"')&&!str_contains($r['body'],'name="how_heard"'),'current hidden field is absent in real Panel form');
        preg_match('/name="_csrf" value="([^"]+)"/',$r['body'],$csrf);preg_match('/name="_operation_key" value="([^"]+)"/',$r['body'],$operation);
        $formPost=['_csrf'=>$csrf[1],'_operation_key'=>$operation[1],'request_type'=>'individual','form_revision'=>$revisionForPanel,'store_owner_name'=>'','store_name'=>'Preserved shop','mobile_number'=>'09120000103'];
        $r=$cluster->request('panel','/partners/cooperation/new','POST',$formPost,[],true);roleCheck($r['status']===200&&str_contains($r['body'],'aria-invalid="true"')&&str_contains($r['body'],'Preserved shop'),'field error preserves posted values in real Panel');
        preg_match('/name="_operation_key" value="([^"]+)"/',$r['body'],$fresh);roleCheck(isset($fresh[1])&&$fresh[1]!==$operation[1],'definitive validation error rotates operation identity safely');
        $formPost['_operation_key']=$fresh[1];$formPost['store_owner_name']='Panel synthetic owner';$r=$cluster->request('panel','/partners/cooperation/new','POST',$formPost,[],true);roleCheck(in_array($r['status'],[302,303],true),'real Panel submits valid cooperation profile');
        $before=(int)$connections['partners']->query('SELECT COUNT(*) FROM cooperation_requests')->fetchColumn();$r=$cluster->request('panel','/partners/cooperation/new','POST',$formPost,[],true);roleCheck((int)$connections['partners']->query('SELECT COUNT(*) FROM cooperation_requests')->fetchColumn()===$before,'repeated browser operation creates no second request');
    }
}
$connections['partners']->exec("CREATE TRIGGER qa_coop_form_audit_failure BEFORE INSERT ON partner_events FOR EACH ROW BEGIN IF NEW.event_type='cooperation.form.published' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic form audit failure'; END IF; END");
try{$r=roleCall('partners','/api/v1/cooperation/form','super_admin','POST',['expected_revision'=>$revisionForPanel,'options'=>['activity_field_options'=>['Recovered option']]]);roleCheck($r['status']===503,'failed configuration audit does not claim success');}finally{$connections['partners']->exec('DROP TRIGGER qa_coop_form_audit_failure');}
roleCheck(roleCall('partners','/api/v1/cooperation/form')['json']['data']['form']['revision']===$revisionForPanel,'failed audit rolls back appended definition revision');
$r=roleCall('partners','/api/v1/cooperation/form','super_admin','POST',['expected_revision'=>$revisionForPanel,'options'=>['activity_field_options'=>['Recovered option']]]);roleStatus($r,200,'definition publish recovers after database failure');$finalRevision=$r['json']['data']['form']['revision'];
$countBefore=(int)$connections['partners']->query('SELECT COUNT(*) FROM cooperation_requests')->fetchColumn();
$connections['partners']->exec("CREATE TRIGGER qa_coop_create_audit_failure BEFORE INSERT ON partner_events FOR EACH ROW BEGIN IF NEW.event_type='cooperation.submitted' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic request audit failure'; END IF; END");
$body=['request_type'=>'individual','form_revision'=>$finalRevision,'data'=>['store_owner_name'=>'Rollback fixture','mobile_number'=>'09120000103']];
try{$r=roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$body,'coop-audit-rollback');roleCheck($r['status']===503,'request audit failure is not reported as success');}finally{$connections['partners']->exec('DROP TRIGGER qa_coop_create_audit_failure');}
roleCheck((int)$connections['partners']->query('SELECT COUNT(*) FROM cooperation_requests')->fetchColumn()===$countBefore,'request and its audit roll back together');
$r=roleCall('partners','/api/v1/cooperation/requests','applicant','POST',$body,'coop-audit-rollback');roleStatus($r,201,'same request key recovers after rolled-back creation');
