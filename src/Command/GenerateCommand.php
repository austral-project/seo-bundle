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

namespace Austral\SeoBundle\Command;

use Austral\Contracts\Entity\EntityInterface;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Generator\UrlParameterGenerator;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\ToolsBundle\Command\Base\Command;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Austral Seo Generate Command.
 *
 * austral:seo:generate [--context=<key>]: generates the URLs of every object with #[UrlParameterObject], in every
 * context or in one ("default_fr", "domain-<domainId>_en"...), as when the objects are saved.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class GenerateCommand extends Command
{
  /**
   * @var string
   */
  protected string $titleCommande = 'Generate the URLs of the objects';

  /**
   * Objects generated between two flushes.
   */
  public const int BATCH_SIZE = 100;

  /**
   * GenerateCommand constructor
   *
   * @param EntityManagerInterface      $entityManager
   * @param UrlObjectRegistry<T>        $urlObjectRegistry
   * @param UrlParameterGenerator<T>    $urlParameterGenerator
   * @param UrlContextProviderInterface $urlContextProvider
   * @param string|null                 $name
   * @param callable|null               $code
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly UrlParameterGenerator $urlParameterGenerator,
    private readonly UrlContextProviderInterface $urlContextProvider,
    ?string $name = null,
    ?callable $code = null
  ) {
    parent::__construct($name, $code);
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this
      ->setDefinition([
        new InputOption('context', 'c', InputOption::VALUE_REQUIRED, 'Key of the URL context ("default_fr", "domain-<domainId>_en"...), every context by default'),
      ])
      ->setDescription($this->titleCommande)
      ->setHelp(
        <<<'EOF'
          The <info>%command.name%</info> command generates the URLs of every object with a URL

            <info>php %command.full_name%</info>
            <info>php %command.full_name% --context=default_fr</info>
          EOF
      )
    ;
  }

  /**
   * executeCommand
   *
   * @param InputInterface  $input
   * @param OutputInterface $output
   *
   * @return void
   *
   * @throws InvalidOptionException when the context does not exist
   */
  protected function executeCommand(InputInterface $input, OutputInterface $output): void
  {
    $context = $this->context($input->getOption('context'));
    foreach ($this->urlObjectRegistry->getClasses() as $class)
    {
      $query = $this->entityManager->createQueryBuilder()->select('root')->from($class, 'root')->getQuery();
      $count = 0;
      foreach ($query->toIterable() as $object)
      {
        if ($object instanceof EntityInterface)
        {
          $this->urlParameterGenerator->generate($object, $context);
          ++$count;
        }
        if (0 === $count % self::BATCH_SIZE)
        {
          $this->save();
        }
      }
      $this->save();
      $this->viewMessage(\sprintf('%s: %d object(s)', $class, $count), self::MESSAGE_TYPE_TEXT);
    }
  }

  /**
   * save
   * Saves the URLs generated for a batch of objects, then frees the memory of the entity manager.
   *
   * @return void
   */
  private function save(): void
  {
    foreach ($this->urlParameterGenerator->getChanges() as $entity)
    {
      $this->entityManager->persist($entity);
    }
    $this->entityManager->flush();
    $this->entityManager->clear();
  }

  /**
   * context
   * The context of the option, null for every context.
   *
   * @param mixed $key
   *
   * @return UrlContext|null
   *
   * @throws InvalidOptionException when the context does not exist
   */
  private function context(mixed $key): ?UrlContext
  {
    if (null === $key || '' === $key)
    {
      return null;
    }
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      if ($context->getKey() === $key)
      {
        return $context;
      }
    }

    throw new InvalidOptionException(\sprintf('Unknown URL context "%s".', \is_scalar($key) ? (string) $key : ''));
  }
}
