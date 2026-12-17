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

use Austral\SeoBundle\Entity\Password as BasePassword;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Password Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_seo_password')]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Password extends BasePassword
{
  public function __construct()
  {
      parent::__construct();
  }
}
