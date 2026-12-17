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

use Austral\SeoBundle\Entity\UrlParameter as BaseUrlParameter;
use Austral\SeoBundle\Repository\UrlParameterRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral UrlParameter Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_seo_url_parameter')]
#[ORM\UniqueConstraint(name: 'austral_seo_url_parameter_object', columns: ['domain_id', 'language', 'object_class', 'object_id'])]
#[ORM\UniqueConstraint(name: 'austral_seo_url_parameter_path', columns: ['domain_id', 'language', 'path'])]
#[ORM\Index(name: 'austral_seo_url_parameter_object_class_id', columns: ['object_class', 'object_id'])]
#[ORM\Entity(repositoryClass: UrlParameterRepository::class)]
#[ORM\HasLifecycleCallbacks]
class UrlParameter extends BaseUrlParameter
{
  public function __construct()
  {
      parent::__construct();
  }
}
