<?php

declare(strict_types=1);

namespace OCA\ExeLearning\Tests\Unit\Service;

use OCA\ExeLearning\Service\EditorHtmlService;
use PHPUnit\Framework\TestCase;

final class EditorHtmlServiceTest extends TestCase {
	private EditorHtmlService $service;

	protected function setUp(): void {
		$this->service = new EditorHtmlService();
	}

	public function testInjectsBaseConfigResilienceAndSaveBridge(): void {
		$html = '<html><head><title>Editor</title></head><body><main>Editor</main></body></html>';

		$result = $this->service->prepare(
			$html,
			'https://cloud.example/custom_apps/exelearning/js/editor/',
		);

		self::assertStringContainsString(
			'<head><base href="https://cloud.example/custom_apps/exelearning/js/editor/">',
			$result,
		);
		self::assertStringContainsString('window.__EXE_EMBEDDING_CONFIG__', $result);
		self::assertStringContainsString('window.fetch = function', $result);
		self::assertStringContainsString("type: 'REQUEST_SAVE'", $result);
		self::assertStringContainsString('SharedExporters.createExporter', $result);
		self::assertStringContainsString('</script></body>', $result);
	}

	/**
	 * The editor serves its new-tab (fullscreen) preview only through its preview
	 * Service Worker, so preview-sw.js must reach the real registration. Every
	 * other worker is rejected, never answered with a fake registration
	 * (ADR-165-01).
	 */
	public function testLetsOnlyThePreviewWorkerRegister(): void {
		$result = $this->service->prepare(
			'<html><head></head><body></body></html>',
			'https://cloud.example/custom_apps/exelearning/js/editor/',
		);

		self::assertStringContainsString(
			'var originalRegister = swContainer.register.bind(swContainer);',
			$result,
		);
		self::assertMatchesRegularExpression(
			'#if \(/\\\\/preview-sw\\\\\.js\$/\.test\(path\)\) \{\s*return originalRegister\(scriptURL, options\);#',
			$result,
		);
		self::assertStringContainsString('return Promise.reject(new Error(', $result);
		self::assertStringNotContainsString('Promise.resolve({', $result);

		$assignment = '/(?:serviceWorker|swContainer)\s*(?:\.\s*register|\[\s*["\']register["\']\s*\])\s*=(?!=)'
			. '|defineProperty\s*\([^,]*,\s*["\']register["\']'
			. '|ServiceWorkerContainer\s*\.\s*prototype/';
		self::assertSame(1, preg_match_all($assignment, $result));
	}

	public function testEscapesBaseHrefAndStillAddsBridgeWithoutHead(): void {
		$html = '<html><body>Editor</body></html>';

		$result = $this->service->prepare(
			$html,
			'https://cloud.example/apps/exelearning/js/editor/?a=1&b="2"',
		);

		self::assertStringNotContainsString('<base href=', $result);
		self::assertStringNotContainsString('window.__EXE_EMBEDDING_CONFIG__', $result);
		self::assertStringContainsString("type: 'REQUEST_SAVE'", $result);
	}
}
