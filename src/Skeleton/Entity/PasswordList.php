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

use Austral\SeoBundle\Entity\PasswordList as BasePasswordList;
use Austral\SeoBundle\Repository\PasswordListRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral PasswordList Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_seo_password_list')]
#[ORM\Entity(repositoryClass: PasswordListRepository::class)]
#[ORM\HasLifecycleCallbacks]
class PasswordList extends BasePasswordList
{
  public function __construct()
  {
      parent::__construct();
  }
}
