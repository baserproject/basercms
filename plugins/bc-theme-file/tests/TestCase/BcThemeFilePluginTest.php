<?php

namespace BcThemeFile\Test\TestCase;

use BaserCore\TestSuite\BcTestCase;
use BcThemeFile\BcThemeFilePlugin;
use BcThemeFile\Controller\Api\Admin\ThemeFilesController;
use BcThemeFile\Controller\Api\Admin\ThemeFoldersController;
use BcThemeFile\Service\Admin\ThemeFilesAdminServiceInterface;
use BcThemeFile\Service\Admin\ThemeFoldersAdminServiceInterface;
use BcThemeFile\Service\ThemeFilesServiceInterface;
use BcThemeFile\Service\ThemeFoldersServiceInterface;
use Cake\Core\Configure;
use Cake\Core\Container;

class BcThemeFilePluginTest extends BcTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->BcThemeFilePlugin = new BcThemeFilePlugin(['name' => 'BcThemeFile']);
    }

    public function tearDown(): void
    {
        unset($this->BcThemeFilePlugin);
        parent::tearDown();
    }

    /**
     * test services
     */
    public function test_services()
    {
        $container = new Container();
        $this->BcThemeFilePlugin->services($container);
        $this->assertTrue($container->has(ThemeFilesServiceInterface::class));
        $this->assertTrue($container->has(ThemeFilesAdminServiceInterface::class));
        $this->assertTrue($container->has(ThemeFoldersServiceInterface::class));
        $this->assertTrue($container->has(ThemeFoldersAdminServiceInterface::class));
    }

    /**
     * 初期のアクセスルール（config/permission.php）の API の項目が、コントローラーのアクションと合っていること
     */
    public function test_apiPermissionDefinition()
    {
        Configure::load('BcThemeFile.permission', 'baser');
        $permission = Configure::read('permission');
        Configure::delete('permission');

        foreach([
            'ThemeFilesApi' => ['theme_files', ThemeFilesController::class],
            'ThemeFoldersApi' => ['theme_folders', ThemeFoldersController::class]
        ] as $group => [$path, $controller]) {
            $expected = [];
            foreach((new \ReflectionClass($controller))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $controller || $method->getName() === 'beforeFilter') continue;
                $expected[] = "/baser/api/admin/bc-theme-file/{$path}/{$method->getName()}.json";
            }
            $this->assertEqualsCanonicalizing($expected, array_column($permission[$group]['items'], 'url'));
        }
    }
}
