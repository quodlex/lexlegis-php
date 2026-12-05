<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\LawScan;
use PHPUnit\Framework\TestCase;

final class LawScanTest extends TestCase
{
    public function testItFindsDuplicateNamesAndSkippedFiles(): void
    {
        $dir = sys_get_temp_dir() . '/lexlegis-scan-' . bin2hex(random_bytes(8));
        mkdir("$dir/sub", recursive: true);
        $law = static fn (string $head) => "<?php $head extends \\Lexlegis\\Law { protected function given(): void {} protected function actions(): array { return []; } protected function check(): void {} }";
        $files = [
            'TwinLaw.php' => $law('namespace ScanA; class TwinLaw'),
            'sub/TwinLaw.php' => $law('namespace ScanB; class TwinLaw'),
            'sub/Hidden.php' => $law('namespace ScanC; class HiddenLaw'),
            'EmptyLaw.php' => '<?php',
            'Support.php' => '<?php',
        ];
        foreach ($files as $file => $source) {
            file_put_contents("$dir/$file", $source);
        }

        try {
            $problems = implode("\n", LawScan::problems($dir));

            $this->assertCount(3, LawScan::problems($dir));
            $this->assertStringContainsString('name twin: ScanA\TwinLaw, ScanB\TwinLaw', $problems);
            $this->assertStringContainsString('ScanC\HiddenLaw: its file', $problems);
            $this->assertStringContainsString('EmptyLaw.php ends in Law.php', $problems);
            $this->assertCount(3, LawScan::classes($dir));
            $this->assertSame([], LawScan::problems("$dir/none"));
        } finally {
            array_map(static fn (string $file) => unlink("$dir/$file"), array_keys($files));
            rmdir("$dir/sub");
            rmdir($dir);
        }
    }
}
