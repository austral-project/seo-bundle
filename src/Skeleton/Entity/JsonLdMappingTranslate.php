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

use Austral\SeoBundle\Entity\JsonLdMappingTranslate as BaseJsonLdMappingTranslate;
use Austral\SeoBundle\Repository\JsonLdMappingTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Json Ld Mapping Translate Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_seo_json_ld_mapping_translate')]
#[ORM\Entity(repositoryClass: JsonLdMappingTranslateRepository::class)]
#[ORM\HasLifecycleCallbacks]
class JsonLdMappingTranslate extends BaseJsonLdMappingTranslate
{
  public function __construct()
  {
      parent::__construct();
  }
}
