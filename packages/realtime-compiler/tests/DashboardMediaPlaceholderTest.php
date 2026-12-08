<?php

declare(strict_types=1);

use Hyde\RealtimeCompiler\Http\DashboardController;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(DashboardController::class)]
class DashboardMediaPlaceholderTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('mediaPlaceholderProvider')]
    public function testGetMediaPlaceholder(string $extension, array $expected)
    {
        $this->assertSame($expected, DashboardController::getMediaPlaceholder($extension));
    }

    public static function mediaPlaceholderProvider(): array
    {
        return [
            'css' => ['css', [
                'label' => 'CSS',
                'mark' => '{}',
                'color' => 'rebeccapurple',
                'rgb' => '102, 51, 153',
                'markColor' => '#fff',
            ]],
            'javascript' => ['js', [
                'label' => 'JavaScript',
                'mark' => 'JS',
                'color' => '#F0DB4F',
                'rgb' => '240, 219, 79',
                'markColor' => '#1c1e24',
            ]],
            'pdf' => ['pdf', [
                'label' => 'PDF',
                'mark' => 'PDF',
                'color' => '#E5252A',
                'rgb' => '229, 37, 42',
                'markColor' => '#fff',
            ]],
            'font' => ['woff', [
                'label' => 'Font',
                'mark' => 'Aa',
                'color' => '#4F46E5',
                'rgb' => '79, 70, 229',
                'markColor' => '#fff',
            ]],
            'data' => ['json', [
                'label' => 'Data',
                'mark' => '[ ]',
                'color' => '#0284C7',
                'rgb' => '2, 132, 199',
                'markColor' => '#fff',
            ]],
            'text' => ['txt', [
                'label' => 'Text',
                'mark' => 'TXT',
                'color' => '#64748B',
                'rgb' => '100, 116, 139',
                'markColor' => '#fff',
            ]],
            'audio' => ['mp3', [
                'label' => 'Audio',
                'mark' => 'AUD',
                'color' => '#D97706',
                'rgb' => '217, 119, 6',
                'markColor' => '#fff',
            ]],
            'video' => ['mp4', [
                'label' => 'Video',
                'mark' => 'VID',
                'color' => '#DB2777',
                'rgb' => '219, 39, 119',
                'markColor' => '#fff',
            ]],
            'archive' => ['zip', [
                'label' => 'Archive',
                'mark' => 'ZIP',
                'color' => '#A16207',
                'rgb' => '161, 98, 7',
                'markColor' => '#fff',
            ]],
            'source map' => ['map', [
                'label' => 'Source map',
                'mark' => 'MAP',
                'color' => '#8b8f9c',
                'rgb' => '139, 143, 156',
                'markColor' => '#fff',
            ]],
            'uppercase extension' => ['PDF', [
                'label' => 'PDF',
                'mark' => 'PDF',
                'color' => '#E5252A',
                'rgb' => '229, 37, 42',
                'markColor' => '#fff',
            ]],
            'unknown extension' => ['docx', [
                'label' => 'File',
                'mark' => 'FILE',
                'color' => '#8b8f9c',
                'rgb' => '139, 143, 156',
                'markColor' => '#fff',
            ]],
        ];
    }
}
