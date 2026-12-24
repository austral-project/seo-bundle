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

namespace Austral\SeoBundle\JsonLd\Variable;

use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\SeoBundle\Event\JsonLdVariablesEvent;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\MappingException as OrmMappingException;
use Doctrine\Persistence\Mapping\MappingException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Object Variable Discoverer.
 *
 * The variables of a class (the object of a page: "%object.…%", an object of a list: "%item.…%"), found in its
 * Doctrine metadata:
 * - its fields of text, date, number and boolean (its identifiers, every field of entity-file, the fields whose name
 *   looks secret, such as "password", "token" or "otp", and the personal data, such as "email", "username",
 *   "phone" / "telephone" or an IP address, left out);
 * - the fields of its translation (entity-translate), read on the object in the current language;
 * - its fields of entity-file, as absolute URLs: Image when they only take images, Url otherwise; a private file is
 *   never a variable (neither its URL nor the name of its file);
 * - the same fields of its relations to one object, on one level ("%object.author.name%");
 * - its relations to several objects, as collections (source of a list), with the class of their objects.
 * The relations to a user (a class implementing Symfony\Component\Security\Core\User\UserInterface: an account of
 * the admin...) are never read. Then JsonLdVariablesEvent lets the application add or remove variables: a field left
 * out here (the email of a contact, the telephone of a shop, the name of the author account) is published only when a
 * listener adds it explicitly. Kept by class for the life of the service (the metadata do not change in a request).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ObjectVariableDiscoverer
{
  /**
   * Names of fields never published: a field (or a relation) whose name contains one of these words is left out
   * ("postalCode", "typeKey" or "spotPrice" are kept: only the codes, keys and one-time passwords of a secret are left
   * out).
   */
  public const string SECRET_FIELD_PATTERN = '/(password|passwd|secret|token|salt|hash|credential|^otp|_otp|(?-i:[a-z0-9]Otp)|selector|fingerprint|(api|private|public|access|secret|encryption|license)_?key|^key$|(auth|reset|confirm|confirmation|activation|verification|validation|security|recovery|backup|unlock)_?code|^code$)/i';

  /**
   * Names of fields of personal data left out by default: email, user name, phone / telephone / mobile.
   */
  public const string PERSONAL_FIELD_PATTERN = '/(e_?mail|user_?name|phone|mobile)/i';

  /**
   * Names of fields of an IP address left out by default ("ip", "ipAddress", "clientIp", "last_ip"; case sensitive, so
   * that "shipping" or "membership" are kept).
   */
  public const string IP_FIELD_PATTERN = '/(^ip($|[A-Z_])|^IP|[a-z0-9]Ip($|[A-Z_])|[a-z0-9]IP|_ip($|_)|^ip_?address$)/';

  /**
   * Doctrine types of the variables.
   */
  private const array DOCTRINE_TYPES = [
    Types::STRING => VariableType::Text,
    Types::TEXT => VariableType::Text,
    Types::ASCII_STRING => VariableType::Text,
    Types::DATE_MUTABLE => VariableType::Date,
    Types::DATE_IMMUTABLE => VariableType::Date,
    Types::DATETIME_MUTABLE => VariableType::Date,
    Types::DATETIME_IMMUTABLE => VariableType::Date,
    Types::DATETIMETZ_MUTABLE => VariableType::Date,
    Types::DATETIMETZ_IMMUTABLE => VariableType::Date,
    Types::INTEGER => VariableType::Number,
    Types::SMALLINT => VariableType::Number,
    Types::BIGINT => VariableType::Number,
    Types::FLOAT => VariableType::Number,
    Types::DECIMAL => VariableType::Number,
    Types::BOOLEAN => VariableType::Boolean,
  ];

  /**
   * Fields of a translation that are not variables.
   */
  private const array TRANSLATE_IGNORED_FIELDS = ['language', 'isReferent'];

  /**
   * Associations that are not variables (entity-translate).
   */
  private const array IGNORED_ASSOCIATIONS = ['translates', 'master'];

  /**
   * @var array<string, array<string, Variable>> variables by group and class
   */
  private array $variables = [];

  /**
   * ObjectVariableDiscoverer constructor
   *
   * @param EntityManagerInterface   $entityManager
   * @param Mapping<object>          $mapping         Fields of entity-file of the entities
   * @param EventDispatcherInterface $eventDispatcher Dispatches JsonLdVariablesEvent
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly Mapping $mapping,
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {
  }

  /**
   * discover
   * The variables of a class in a group (Object: "object.…", Item: "item.…"), by name; none for a class that is not
   * an entity.
   *
   * @param class-string  $class
   * @param VariableGroup $group Object or Item
   *
   * @return array<string, Variable>
   */
  public function discover(string $class, VariableGroup $group = VariableGroup::Object): array
  {
    $key = $group->value.'|'.$class;
    if (!isset($this->variables[$key]))
    {
      $variables = [];
      $metadata = $this->metadata($class);
      if (null !== $metadata)
      {
        $variables = $this->fields($metadata, $group, $group->value.'.', '', null);
        foreach ($metadata->getAssociationNames() as $association)
        {
          if (\in_array($association, self::IGNORED_ASSOCIATIONS, true) || $this->isExcluded($association))
          {
            continue;
          }
          /** @var class-string $targetClass */
          $targetClass = $metadata->getAssociationTargetClass($association);
          // A user (an account of the admin...) is never read: its email, its user name, its roles...
          if (is_a($targetClass, UserInterface::class, true))
          {
            continue;
          }
          if ($metadata->isCollectionValuedAssociation($association))
          {
            $name = "{$group->value}.{$association}";
            $variables[$name] = new Variable($name, VariableType::Collection, $group, $this->label($association), path: $association, itemClass: $targetClass);
            continue;
          }
          $targetMetadata = $this->metadata($targetClass);
          if (null !== $targetMetadata)
          {
            $variables += $this->fields($targetMetadata, $group, "{$group->value}.{$association}.", "{$association}.", $this->label($association));
          }
        }
      }
      $event = new JsonLdVariablesEvent($class, $group, $variables);
      $this->eventDispatcher->dispatch($event, JsonLdVariablesEvent::NAME);
      $this->variables[$key] = $event->getVariables();
    }

    return $this->variables[$key];
  }

  /**
   * fields
   * The variables of the fields of an entity, of its translation and of its files.
   *
   * @param ClassMetadata<object> $metadata
   * @param VariableGroup         $group
   * @param string                $namePrefix  "object." or "object.<relation>."
   * @param string                $pathPrefix  "" or "<relation>."
   * @param string|null           $parentLabel Label of the relation
   *
   * @return array<string, Variable>
   */
  private function fields(ClassMetadata $metadata, VariableGroup $group, string $namePrefix, string $pathPrefix, ?string $parentLabel): array
  {
    $files = $this->fileFields($metadata->getName());
    $variables = [];
    foreach ($this->scalarFields($metadata, $files) as $field => $type)
    {
      $variables[$namePrefix.$field] = new Variable($namePrefix.$field, $type, $group, $this->label($field), $parentLabel, $pathPrefix.$field);
    }
    // The fields of the translation, read on the master in the current language
    if ($metadata->hasAssociation('translates'))
    {
      $translateMetadata = $this->metadata($metadata->getAssociationTargetClass('translates'));
      if (null !== $translateMetadata)
      {
        foreach ($this->scalarFields($translateMetadata, $files + $this->fileFields($translateMetadata->getName())) as $field => $type)
        {
          if (!\in_array($field, self::TRANSLATE_IGNORED_FIELDS, true))
          {
            $variables[$namePrefix.$field] ??= new Variable($namePrefix.$field, $type, $group, $this->label($field), $parentLabel, $pathPrefix.$field);
          }
        }
      }
    }
    foreach ($files as $field => $type)
    {
      // A private file is never published
      if (null !== $type)
      {
        $variables[$namePrefix.$field] = new Variable($namePrefix.$field, $type, $group, $this->label($field), $parentLabel, $pathPrefix.$field, true);
      }
    }

    return $variables;
  }

  /**
   * scalarFields
   * The fields of text, date, number and boolean of an entity, without its identifiers, its files (public or private)
   * and its secret or personal fields.
   *
   * @param ClassMetadata<object>            $metadata
   * @param array<string, VariableType|null> $files    Fields of files (null: private), left out
   *
   * @return array<string, VariableType>
   */
  private function scalarFields(ClassMetadata $metadata, array $files): array
  {
    $fields = [];
    foreach ($metadata->getFieldNames() as $field)
    {
      // An embedded field ("a.b"), an identifier, a file (even private: the name of its file) or a secret is not a
      // variable
      if (str_contains($field, '.') || $metadata->isIdentifier($field) || \array_key_exists($field, $files) || $this->isExcluded($field))
      {
        continue;
      }
      $type = self::DOCTRINE_TYPES[(string) $metadata->getTypeOfField($field)] ?? null;
      if (null !== $type)
      {
        $fields[$field] = $type;
      }
    }

    return $fields;
  }

  /**
   * fileFields
   * The fields of entity-file of a class: Image when they only take images, Url otherwise, null for a private file
   * (never published, but still left out of the fields of text).
   *
   * @param string $class
   *
   * @return array<string, VariableType|null>
   */
  private function fileFields(string $class): array
  {
    $fields = [];
    foreach ($this->mapping->getFieldsMappingByClass($class, FieldFileMapping::class) as $fieldMapping)
    {
      if (!$fieldMapping instanceof FieldFileMapping)
      {
        continue;
      }
      $field = $fieldMapping->getFieldname();
      if (null === $field)
      {
        continue;
      }
      $fields[$field] = match (true)
      {
        $fieldMapping->uploadParameters->isPrivate() => null,
        'picture' === $fieldMapping->uploadParameters->getTypeFile() => VariableType::Image,
        default => VariableType::Url,
      };
    }

    return $fields;
  }

  /**
   * isExcluded
   * Whether a field or a relation is left out by its name: a secret (SECRET_FIELD_PATTERN) or a personal data
   * (PERSONAL_FIELD_PATTERN, IP_FIELD_PATTERN); JsonLdVariablesEvent adds it back when it must be published.
   *
   * @param string $name
   *
   * @return bool
   */
  private function isExcluded(string $name): bool
  {
    return 1 === preg_match(self::SECRET_FIELD_PATTERN, $name)
      || 1 === preg_match(self::PERSONAL_FIELD_PATTERN, $name)
      || 1 === preg_match(self::IP_FIELD_PATTERN, $name);
  }

  /**
   * metadata
   * The Doctrine metadata of a class, null when it is not an entity.
   *
   * @param string $class
   *
   * @return ClassMetadata<object>|null
   */
  private function metadata(string $class): ?ClassMetadata
  {
    try
    {
      return class_exists($class) && !$this->entityManager->getMetadataFactory()->isTransient($class) ? $this->entityManager->getClassMetadata($class) : null;
    }
    catch (MappingException|OrmMappingException)
    {
      return null;
    }
  }

  /**
   * label
   * Translation key of a field (domain austral), the one of the forms of the admin.
   *
   * @param string $field
   *
   * @return string
   */
  private function label(string $field): string
  {
    return "fields.{$field}.entitled";
  }
}
