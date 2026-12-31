<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Test\TestCase\Lib;

use BaserCore\TestSuite\BcTestCase;
use BcMcp\Lib\SecretMasker;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SecretMaskerTest
 */
class SecretMaskerTest extends BcTestCase
{

    /**
     * test mask
     */
    #[DataProvider('maskDataProvider')]
    public function testMask(string $content, string $expected)
    {
        $this->assertSame($expected, SecretMasker::mask($content));
    }

    public static function maskDataProvider(): array
    {
        return [
            ['{"password": "Abc12", "x": "keep"}', '{"password": "***", "x": "keep"}'],
            ['{"password_1":"Abc12","password2":"Abc12"}', '{"password_1":"***","password2":"***"}'],
            ['{"password":"ab\"cd","x":"keep"}', '{"password":"***","x":"keep"}'],
            ['{"password":"ab\\\\","x":"keep"}', '{"password":"***","x":"keep"}'],
            ['{"password":12345678,"x":1}', '{"password":"***","x":1}'],
            ['{"password":"","x":"keep"}', '{"password":"***","x":"keep"}'],
            ['grant_type=refresh&refresh_token=abc&x=keep', 'grant_type=refresh&refresh_token=***&x=keep'],
            ['/bc-mcp/oauth2/authorize?code=abc&x=keep', '/bc-mcp/oauth2/authorize?code=***&x=keep'],
            ['Authorization: Bearer abc.def', 'Authorization: Bearer ***'],
            ['{"title":"お知らせ"}', '{"title":"お知らせ"}'],
        ];
    }

    /**
     * test mask - 長い値があっても、ほかの値も含めて秘密情報を残さない
     */
    public function testMaskLongValue()
    {
        $long = str_repeat('a', 2000000);
        $this->assertSame(
            '{"token":"***","password":"***"}',
            SecretMasker::mask('{"token":"' . $long . '","password":"Abc12"}')
        );
        $this->assertStringNotContainsString('Abc12', SecretMasker::mask('{"file":"' . $long . '","password":"Abc12"}'));
    }

}
