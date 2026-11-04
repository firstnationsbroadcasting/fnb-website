<?php
namespace Drupal\site_content\Form;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\site_content\Publishing\{PublishSettings, PublishJobs};
final class StaticPublishForm extends FormBase {
  public function getFormId(): string { return 'site_static_publish'; }
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#cache']['max-age'] = 0;
    try {
      $c = PublishSettings::load();
      $form['intro'] = ['#markup'=>'<p>Export the public website or synchronize it to S3. Settings are maintained in config/static-publish.yml. Credentials are never displayed or exported.</p>'];
      $form['preview_help'] = ['#markup'=>'<p>Downloads include stylesheets, images, fonts and scripts in the static-assets folder. Extract the entire archive and keep that folder with the pages. For full navigation and embedded content, preview through a local web server.</p>'];
      $form['destination'] = ['#type'=>'item','#title'=>$this->t('Destination'),'#plain_text'=>$c['aws']['bucket'] ? PublishSettings::destination($c) : 'Not configured'];
      $form['url'] = ['#type'=>'item','#title'=>$this->t('Public URL'),'#plain_text'=>$c['site']['public_url']];
      $form['cleanup'] = ['#type'=>'item','#title'=>$this->t('Obsolete S3 files'),'#plain_text'=>$c['publish']['delete_obsolete_files'] ? 'Deleted within the configured destination after a successful upload.' : 'Kept.'];
      $heartbeat = PublishJobs::root() . '/heartbeat';
      $form['worker'] = ['#type'=>'item','#title'=>$this->t('Worker'),'#plain_text'=>is_file($heartbeat) && filemtime($heartbeat) > time()-120 ? 'Available (or processing a job).' : 'No recent heartbeat. Start the publisher service.'];
      $form['actions'] = ['#type'=>'actions'];
      $form['actions']['export'] = ['#type'=>'submit','#value'=>$this->t('Export only'),'#name'=>'export'];
      try { PublishSettings::assertPublishable($c); $enabled = TRUE; } catch (\RuntimeException $e) { $enabled = FALSE; }
      $form['actions']['publish'] = ['#type'=>'submit','#value'=>$this->t('Publish to S3'),'#name'=>'publish','#disabled'=>!$enabled];
      $form['refresh'] = ['#type'=>'link','#title'=>$this->t('Refresh status'),'#url'=>Url::fromRoute('site_content.publish')];
      $rows = [];
      foreach (array_slice(PublishJobs::all(), 0, 20) as $job) {
        $download = is_file(PublishJobs::path($job['id']) . '/site.tar.gz') ? ['data'=>['#type'=>'link','#title'=>$this->t('Download export'),'#url'=>Url::fromRoute('site_content.publish_download',['id'=>$job['id']])]] : '';
        $rows[] = [gmdate('Y-m-d H:i:s', $job['created']) . ' UTC', $job['mode'], $job['status'], ['data'=>['#plain_text'=>$job['message'] . (!empty($job['result']['warnings']) ? ' Warnings: ' . implode('; ', $job['result']['warnings']) : '')]], $download];
      }
      $form['jobs'] = ['#type'=>'table','#header'=>['Submitted','Action','Status','Details','Export'],'#rows'=>$rows,'#empty'=>$this->t('No exports yet.')];
    } catch (\RuntimeException $e) { $form['error'] = ['#plain_text'=>$e->getMessage()]; }
    return $form;
  }
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $mode = $form_state->getTriggeringElement()['#name'];
      PublishJobs::enqueue($mode, PublishSettings::load(), (int) $this->currentUser()->id());
      $this->messenger()->addStatus($this->t('Publication queued. Refresh status to see progress.'));
    } catch (\RuntimeException $e) { $this->messenger()->addError($e->getMessage()); }
    $form_state->setRedirect('site_content.publish');
  }
}
