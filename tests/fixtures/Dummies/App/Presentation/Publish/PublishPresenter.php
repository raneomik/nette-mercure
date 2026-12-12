<?php

declare(strict_types=1);

namespace Tests\Fixtures\Dummies\App\Presentation\Publish;

use Nette\Application\UI\Presenter;
use Raneomik\NetteMercure\Broadcaster;

/**
 * @testCase
 */
final class PublishPresenter extends Presenter
{
    public function __construct(
        private readonly Broadcaster $broadcaster,
    ) {
    }

    public function renderDefault(): never
    {
        $this->setLayout(false);
        $this->broadcaster->broadcast('test', 'Hello world!');

        $this->sendJson([
            'data' => 'published',
        ]);
    }
}
