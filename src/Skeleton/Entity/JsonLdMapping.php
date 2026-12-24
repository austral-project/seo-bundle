##php##
/*
 * This file is autogenerate and part of the Austral Seo Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App\Entity\Austral\SeoBundle;

use Austral\SeoBundle\Entity\JsonLdMapping as BaseJsonLdMapping;
use Austral\SeoBundle\Repository\JsonLdMappingRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Json Ld Mapping Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_seo_json_ld_mapping')]
#[ORM\Index(name: 'austral_seo_json_ld_mapping_object_class', columns: ['object_class'])]
#[ORM\Entity(repositoryClass: JsonLdMappingRepository::class)]
#[ORM\HasLifecycleCallbacks]
class JsonLdMapping extends BaseJsonLdMapping
{
  public function __construct()
  {
      parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return JsonLdMappingTranslate::class;
  }
}
