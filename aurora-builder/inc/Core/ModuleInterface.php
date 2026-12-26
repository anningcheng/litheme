<?php
namespace Litheme\Core;

interface ModuleInterface {
	public function id(): string;
	public function fields(): array;
	public function assets(array $settings): array;
	public function style_css(array $settings, string $id): string;
	public function render(array $settings, array $context, Renderer $renderer): string;
}
