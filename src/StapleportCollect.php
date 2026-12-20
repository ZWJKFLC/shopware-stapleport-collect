<?php declare(strict_types=1);

namespace Stapleport\Shopware;

use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\DeactivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Util\PluginIdProvider;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

final class StapleportCollect extends Plugin
{
    public function install(InstallContext $installContext): void
    {
        $context = $installContext->getContext();
        $this->container->get('payment_method.repository')->upsert([[
            'id' => self::method(),
            'pluginId' => $this->container->get(PluginIdProvider::class)->getPluginIdByBaseClass(self::class, $context),
            'handlerIdentifier' => Handler::class,
            'technicalName' => 'stapleport_collect',
            'name' => 'Stapleport Collect',
            'description' => 'Check the network, asset, amount and expiry on the payment page before sending.',
            'afterOrderEnabled' => false,
            'active' => false,
        ]], $context);
    }

    public static function method(): string
    {
        return Uuid::fromStringToHex(self::class);
    }

    public function activate(ActivateContext $activateContext): void
    {
        $this->toggle($activateContext->getContext(), true);
    }

    public function deactivate(DeactivateContext $deactivateContext): void
    {
        $this->toggle($deactivateContext->getContext(), false);
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        $this->toggle($uninstallContext->getContext(), false);
    }

    private function toggle(Context $context, bool $active): void
    {
        $this->container->get('payment_method.repository')->update([[
            'id' => self::method(), 'active' => $active,
        ]], $context);
    }
}
