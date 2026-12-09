<?php

namespace Drupal\openy\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Update\UpdateHookRegistry;

/**
 * Update requirement changes of the profile.
 */
class UpdateRequirementsHooks {

  /**
   * The update that installs the text_with_summary module.
   */
  const TEXT_WITH_SUMMARY_UPDATE = 11004;

  public function __construct(
    protected ModuleHandlerInterface $moduleHandler,
    protected ModuleExtensionList $moduleList,
    protected UpdateHookRegistry $updateRegistry,
  ) {}

  /**
   * Implements hook_update_requirements_alter().
   *
   * Core 12 refuses to update a site that has text_with_summary fields while
   * the module is not installed. The profile installs the module in an update
   * of its own, so the refusal is lifted only while that update is pending
   * and the module code is there to install.
   */
  #[Hook('update_requirements_alter')]
  public function updateRequirementsAlter(array &$requirements): void {
    if (isset($requirements['text_with_summary']) && $this->textWithSummaryUpdateWillInstall()) {
      unset($requirements['text_with_summary']);
    }
  }

  /**
   * Checks that the pending update of the profile installs text_with_summary.
   *
   * @return bool
   *   TRUE when the module is off, its code exists and the update is pending.
   */
  protected function textWithSummaryUpdateWillInstall(): bool {
    if ($this->moduleHandler->moduleExists('text_with_summary') || !$this->moduleList->exists('text_with_summary')) {
      return FALSE;
    }
    $this->moduleHandler->loadInclude('openy', 'install');
    $pending = $this->updateRegistry->getInstalledVersion('openy') < static::TEXT_WITH_SUMMARY_UPDATE;
    return $pending && in_array(static::TEXT_WITH_SUMMARY_UPDATE, $this->updateRegistry->getAvailableUpdates('openy'), TRUE);
  }

}
