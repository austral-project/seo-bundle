<?php

/*
 * This file is part of the Austral Seo Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\SeoBundle\Tests\Validator;

use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\DependencyInjection\Configuration;
use Austral\SeoBundle\Validator\AllowedDomain;
use Austral\SeoBundle\Validator\AllowedDomainValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * An absolute destination of a redirection goes to an allowed host only (no open redirection); a path of the site is
 * always valid.
 *
 * @extends ConstraintValidatorTestCase<AllowedDomainValidator>
 */
#[CoversClass(AllowedDomainValidator::class)]
#[CoversClass(AllowedDomain::class)]
final class AllowedDomainValidatorTest extends ConstraintValidatorTestCase
{
  /**
   * @return iterable<string, array{string|null}>
   */
  public static function validValues(): iterable
  {
    yield 'null' => [null];
    yield 'empty' => [''];
    yield 'path' => ['/products/shoes'];
    yield 'path without slash' => ['products'];
    yield 'allowed host' => ['https://www.partner.test/page'];
    yield 'allowed host in upper case' => ['HTTPS://WWW.PARTNER.TEST/page'];
    yield 'other allowed host' => ['http://shop.test'];
    yield 'allowed host with a port' => ['https://www.partner.test:8443/page'];
    yield 'path with a query' => ['/search?q=shoes&page=2'];
    yield 'anchor' => ['#section'];
    yield 'path with a query and an anchor' => ['/search?q=shoes#results'];
    yield 'path with reserved characters' => ["/a-b_c.d~e!$&'()*+,;=:@%20/f"];
  }

  #[DataProvider('validValues')]
  public function testAValidDestination(?string $value): void
  {
    $this->validator->validate($value, new AllowedDomain());

    $this->assertNoViolation();
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function otherHosts(): iterable
  {
    yield 'other host' => ['https://evil.test/page', 'evil.test'];
    yield 'sub-domain of an allowed host' => ['https://evil.www.partner.test/', 'evil.www.partner.test'];
  }

  #[DataProvider('otherHosts')]
  public function testAnotherHostIsRefused(string $value, string $host): void
  {
    $constraint = new AllowedDomain();

    $this->validator->validate($value, $constraint);

    $this->buildViolation('austral_seo.allowed_domain.not_allowed')->setParameter('{{ domain }}', $host)->assertRaised();
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function invalidValues(): iterable
  {
    yield 'without host' => ['https:///page'];
    yield 'backslash' => ['\\evil.com'];
    yield 'slash and backslash' => ['/\\evil.com'];
    yield 'protocol-relative' => ['//evil.com'];
    yield 'backslash before an allowed host' => ['https://evil.com\\@www.partner.test'];
    yield 'allowed host as user' => ['https://www.partner.test@evil.test/'];
    yield 'javascript' => ['javascript:alert(1)'];
    yield 'data' => ['data:text/html,<script>'];
    yield 'other scheme' => ['ftp://www.partner.test/'];
    yield 'tab' => ["/\t/evil.com"];
    yield 'line feed in a URL' => ["https://www.partner.test/\nLocation: x"];
    yield 'space' => ['/a page'];
    yield 'line feed at the end' => ["/page\n"];
    yield 'line feed at the end of the query' => ["/page?q=x\n"];
    yield 'space in the query' => ['/page?q=x y'];
    yield 'backslash in the query' => ['/page?q=\\evil'];
    yield 'two fragments' => ['/a?b?c#d#e'];
  }

  /**
   * Neither a path of the site nor an absolute http / https URL whose host can be read safely.
   */
  #[DataProvider('invalidValues')]
  public function testAnInvalidDestination(string $value): void
  {
    $this->validator->validate($value, new AllowedDomain());

    $this->buildViolation('austral_seo.allowed_domain.invalid')->assertRaised();
  }

  public function testTheMessagesCanBeChanged(): void
  {
    $this->validator->validate('https://evil.test/', new AllowedDomain(message: 'my.message', invalidMessage: 'my.invalid'));
    $this->validator->validate('//evil.test/', new AllowedDomain(message: 'my.message', invalidMessage: 'my.invalid'));

    $this->buildViolation('my.message')->setParameter('{{ domain }}', 'evil.test')
      ->buildNextViolation('my.invalid')
      ->assertRaised();
  }

  public function testAValueThatIsNotAString(): void
  {
    $this->expectException(UnexpectedValueException::class);

    $this->validator->validate(12, new AllowedDomain());
  }

  public function testAnotherConstraint(): void
  {
    $this->expectException(UnexpectedTypeException::class);

    $this->validator->validate('https://evil.test/', new NotBlank());
  }

  /**
   * Without allowed domain, every absolute destination is refused.
   */
  public function testNoAllowedDomainByDefault(): void
  {
    $validator = new AllowedDomainValidator(new SeoConfiguration(new Processor()->processConfiguration(new Configuration(), [])));
    $validator->initialize($this->context);

    $validator->validate('https://www.partner.test/', new AllowedDomain());

    $this->buildViolation('austral_seo.allowed_domain.not_allowed')->setParameter('{{ domain }}', 'www.partner.test')->assertRaised();
  }

  protected function createValidator(): ConstraintValidatorInterface
  {
    $config = new Processor()->processConfiguration(new Configuration(), [['redirection' => ['allowed_domains' => ['www.partner.test', 'Shop.test']]]]);

    return new AllowedDomainValidator(new SeoConfiguration($config));
  }
}
