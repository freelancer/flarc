<?php

final class ArcanistPsalmLinterTestCase
  extends ArcanistExternalLinterTestCase {

  protected function getLinter() {
    $config_path = new TempFile('psalm.xml');
    $config_content = <<<EOT
<?xml version="1.0"?>
<psalm
    totallyTyped="false"
    resolveFromConfigFile="true"
    xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
    xmlns="https://getpsalm.org/schema/config"
    xsi:schemaLocation="https://getpsalm.org/schema/config vendor/vimeo/psalm/config.xsd"
>
    <projectFiles>
        <directory name="." />
    </projectFiles>

    <issueHandlers>
        <LessSpecificReturnType errorLevel="info" />
    </issueHandlers>
</psalm>
EOT;

    Filesystem::writeFile(
      $config_path,
      $config_content);

    $linter = parent::getLinter();
    $linter->setLinterConfigurationValue(
      'psalm.config',
      (string)$config_path);

    return $linter;
  }

  public function testLinter(): void {
    $this->executeTestsInDirectory(__DIR__.'/psalm/');
  }

  public function testThreadsDefault(): void {
    $this->withThreadsEnv(null, function () {
      $linter = new ArcanistPsalmLinter();
      $this->assertEqual(4, $linter->getThreads());
      $this->assertTrue(in_array('--threads=4', $this->getFlags($linter)));
    });
  }

  public function testThreadsFromConfig(): void {
    $this->withThreadsEnv(null, function () {
      $linter = new ArcanistPsalmLinter();
      $linter->setLinterConfigurationValue('psalm.threads', 2);
      $this->assertEqual(2, $linter->getThreads());
      $this->assertTrue(in_array('--threads=2', $this->getFlags($linter)));
    });
  }

  public function testThreadsEnvOverridesConfig(): void {
    $this->withThreadsEnv('1', function () {
      $linter = new ArcanistPsalmLinter();
      $linter->setLinterConfigurationValue('psalm.threads', 8);
      $this->assertEqual(1, $linter->getThreads());
      $this->assertTrue(in_array('--threads=1', $this->getFlags($linter)));
    });
    $this->withThreadsEnv('', function () {
      $linter = new ArcanistPsalmLinter();
      $this->assertEqual(4, $linter->getThreads());
    });
  }

  public function testThreadsRejectsInvalid(): void {
    foreach ([0, 100, -1, 2.0, true, 'abc'] as $value) {
      $caught = null;
      try {
        (new ArcanistPsalmLinter())
          ->setLinterConfigurationValue('psalm.threads', $value);
      } catch (ArcanistUsageException $ex) {
        $caught = $ex;
      }
      $this->assertTrue(
        $caught !== null,
        pht('psalm.threads %s', json_encode($value)));
    }

    foreach (['0', '100', 'abc', '2 ', '02', '-1', '1.5'] as $value) {
      $caught = null;
      $this->withThreadsEnv($value, function () use (&$caught) {
        try {
          (new ArcanistPsalmLinter())->getThreads();
        } catch (ArcanistUsageException $ex) {
          $caught = $ex;
        }
      });
      $this->assertTrue(
        $caught !== null,
        pht('%s=%s', ArcanistPsalmLinter::ENV_THREADS, $value));
    }
  }

  private function getFlags(ArcanistPsalmLinter $linter): array {
    // bound closure: ReflectionMethod::setAccessible() is deprecated in PHP 8.5
    $get = function () {
      return $this->getMandatoryFlags();
    };
    $bound = Closure::bind($get, $linter, ArcanistPsalmLinter::class);
    return $bound();
  }

  private function withThreadsEnv(?string $value, callable $fn): void {
    $name = ArcanistPsalmLinter::ENV_THREADS;
    $old = getenv($name);
    putenv($value === null ? $name : "{$name}={$value}");
    try {
      $fn();
    } finally {
      putenv($old === false ? $name : "{$name}={$old}");
    }
  }
}
