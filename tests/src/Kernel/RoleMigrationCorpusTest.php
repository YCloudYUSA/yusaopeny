<?php

declare(strict_types=1);

namespace Drupal\Tests\openy\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks openy_update_12001() against the Lean model of the role migration.
 *
 * The fixture holds, for every role of the corpus, the answer of the model's
 * moveRole and, for whole sites, the answer of its updateHook. Both are
 * generated from the proved specification, see the header of the fixture.
 *
 * The roles are written straight to config, the way an 11.4 site holds them:
 * saving a role through the API drops the undefined "access toolbar".
 */
#[Group('openy')]
#[RunTestsInSeparateProcesses]
class RoleMigrationCorpusTest extends KernelTestBase {

  /**
   * Model permission to Drupal permission, taken from the fixture header.
   *
   * @var string[]
   */
  protected array $permissionMap = [];

  /**
   * {@inheritdoc}
   *
   * The toolbar stub defines no permission, as on core 12. The navigation
   * module is off before the update, as on an 11.4 site.
   */
  protected static $modules = ['system', 'user', 'toolbar'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $profile_dir = DRUPAL_ROOT . '/' . \Drupal::service('extension.list.profile')->getPath('openy');
    require_once $profile_dir . '/openy.install';
    $this->permissionMap = self::loadFixture()['permission_map'];
    $this->assertEnvironmentMatchesModel();
  }

  /**
   * Provides the sites to update, one fresh site per test run.
   *
   * The first site holds every role of the fixture's "cases" (each answer is
   * the model's moveRole); the others are the fixture's whole-site cases (each
   * answer is the model's updateHook).
   *
   * @return array
   *   Pairs of the model's Site before and after the update, keyed by name.
   */
  public static function siteProvider(): array {
    $fixture = self::loadFixture();
    $cases = $fixture['cases'];
    $sites = ['cases' => [
      ['navOn' => FALSE, 'roles' => array_column($cases, 'role')],
      ['navOn' => TRUE, 'roles' => array_column($cases, 'expected')],
    ]];
    foreach ($fixture['sites'] as $site) {
      $sites[$site['name']] = [$site['before'], $site['after']];
    }
    return $sites;
  }

  /**
   * Runs the update on a site and compares it with the model, then repeats it.
   *
   * @param array $before
   *   The model's Site before the update.
   * @param array $after
   *   The model's Site after the update.
   */
  #[DataProvider('siteProvider')]
  public function testUpdateMatchesModel(array $before, array $after): void {
    $this->createRoles($before['roles']);
    openy_update_12001();
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists('navigation'), 'Navigation is on after the update.');
    $this->assertSame([], $this->mismatches($after['roles']), 'Roles that differ from the model.');

    $first_run = $this->roleSnapshot();
    openy_update_12001();
    $this->assertSame($first_run, $this->roleSnapshot(), 'The second run changes nothing.');
  }

  /**
   * Describes every role that differs from the model's answer.
   *
   * @param array $expected_roles
   *   The model's roles after the update, in the order they were created.
   *
   * @return string[]
   *   One line per differing role.
   */
  protected function mismatches(array $expected_roles): array {
    $lines = [];
    foreach ($expected_roles as $index => $expected) {
      $line = $this->describeMismatch($this->roleId($index), $expected);
      if ($line !== NULL) {
        $lines[] = $line;
      }
    }
    return $lines;
  }

  /**
   * Compares one role with the model's answer; permissions order-free.
   *
   * Duplicates count: the lists are sorted, not made unique.
   *
   * @param string $id
   *   The role id.
   * @param array $expected
   *   The model's Role after the update.
   *
   * @return string|null
   *   A description of the difference, or NULL when the role matches.
   */
  protected function describeMismatch(string $id, array $expected): ?string {
    $role = Role::load($id);
    // getPermissions() hides the stored list of an admin role.
    $actual = ['isAdmin' => $role->isAdmin(), 'perms' => $role->get('permissions')];
    $wanted = ['isAdmin' => $expected['isAdmin'], 'perms' => $this->toDrupalPermissions($expected['perms'])];
    sort($actual['perms']);
    sort($wanted['perms']);
    if ($actual === $wanted) {
      return NULL;
    }
    return $id . ': got ' . json_encode($actual) . ', model says ' . json_encode($wanted);
  }

  /**
   * Checks the test site is the one the model assumes.
   *
   * Core 12 defines "access toolbar" nowhere (the stub has no permissions)
   * and "access navigation" only while navigation is on.
   */
  protected function assertEnvironmentMatchesModel(): void {
    $defined = array_keys(\Drupal::service('user.permissions')->getPermissions());
    $this->assertNotContains('access toolbar', $defined);
    $this->assertNotContains('access navigation', $defined);
    $this->assertContains('access content', $defined);
    $this->assertContains('administer site configuration', $defined);
    $this->assertFalse(\Drupal::moduleHandler()->moduleExists('navigation'));
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists('toolbar'));
  }

  /**
   * Writes the model's roles to config, as an 11.4 site holds them.
   *
   * @param array $roles
   *   The model's Roles.
   */
  protected function createRoles(array $roles): void {
    foreach ($roles as $index => $role) {
      $this->createRole($index, $role);
    }
  }

  /**
   * Writes one role straight to config, keeping undefined permissions.
   *
   * @param int $index
   *   The position of the role in the site.
   * @param array $role
   *   The model's Role.
   */
  protected function createRole(int $index, array $role): void {
    $id = $this->roleId($index);
    $this->config('user.role.' . $id)->setData([
      'langcode' => 'en',
      'status' => TRUE,
      'dependencies' => [],
      'id' => $id,
      'label' => $id,
      'weight' => $index,
      'is_admin' => $role['isAdmin'],
      'permissions' => $this->toDrupalPermissions($role['perms']),
    ])->save();
  }

  /**
   * Returns the stored data of every role, to compare two runs.
   *
   * @return array
   *   Role config data by role id.
   */
  protected function roleSnapshot(): array {
    $snapshot = [];
    foreach (Role::loadMultiple() as $id => $role) {
      $snapshot[$id] = $role->toArray();
    }
    return $snapshot;
  }

  /**
   * Maps the model's permissions to Drupal permission names.
   *
   * @param string[] $perms
   *   Model permissions: "toolbar", "navigation" or "other:<n>".
   *
   * @return string[]
   *   Drupal permission names, in the same order.
   */
  protected function toDrupalPermissions(array $perms): array {
    return array_map(fn(string $perm): string => $this->permissionMap[$perm], $perms);
  }

  /**
   * Builds the id of the role at a position in the site.
   */
  protected function roleId(int $index): string {
    return sprintf('case_%03d', $index);
  }

  /**
   * Reads the corpus fixture.
   *
   * @return array
   *   The decoded fixture.
   */
  protected static function loadFixture(): array {
    $path = dirname(__DIR__, 2) . '/fixtures/role_migration_corpus.json';
    return json_decode(file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
  }

}
