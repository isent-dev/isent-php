<?php

declare(strict_types=1);

namespace Isent\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\MailManager;
use Illuminate\Support\ServiceProvider;
use Isent\Client;
use Isent\Symfony\Mailer\IsentApiTransport;

/**
 * Registers the isent client (`app(Isent\Client::class)`) and the `isent` mail transport. Auto-discovered.
 *
 *  - `ISENT_API_KEY` (or `services.isent.key`) is the API key; `services.isent.base_url` overrides the API URL.
 *  - `MAIL_MAILER=isent` sends mail through isent: the `isent` mailer is added to `mail.mailers` when your
 *    config/mail.php does not define it. A mailer can set its own `key` and `base_url`; what it leaves out comes
 *    from `services.isent`.
 */
final class IsentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, static function (Application $app): Client {
            $config = $app->make(Repository::class);

            return new Client(apiKey: self::string($config->get('services.isent.key')), baseUrl: self::string($config->get('services.isent.base_url')));
        });
        $this->app->alias(Client::class, 'isent');

        $config = $this->app->make(Repository::class);
        if (!$config->has('mail.mailers.isent')) {
            $config->set('mail.mailers.isent', ['transport' => 'isent']);
        }

        $this->callAfterResolving('mail.manager', function (MailManager $manager): void {
            $manager->extend('isent', function (array $config): IsentApiTransport {
                $key = self::string($config['key'] ?? null);
                $baseUrl = self::string($config['base_url'] ?? null);
                if ($key === null && $baseUrl === null) {
                    return new IsentApiTransport($this->app->make(Client::class));
                }
                // The mailer's own key or URL; what it leaves out comes from services.isent.
                $services = $this->app->make(Repository::class);

                return new IsentApiTransport(new Client(
                    apiKey: $key ?? self::string($services->get('services.isent.key')),
                    baseUrl: $baseUrl ?? self::string($services->get('services.isent.base_url')),
                ));
            });
        });
    }

    private static function string(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
