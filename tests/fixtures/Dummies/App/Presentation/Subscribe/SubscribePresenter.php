<?php

declare(strict_types=1);

namespace Tests\Fixtures\Dummies\App\Presentation\Subscribe;

use Nette\Application\Attributes\Parameter;
use Nette\Application\UI\Presenter;
use Raneomik\NetteMercure\Subscriber;

/**
 * @testCase
 */
final class SubscribePresenter extends Presenter
{
    #[Parameter]
    public ?string $hub = null;

    /**
     * @var array|string|string[]
     */
    #[Parameter]
    public array|string $topics = ['*'];

    public function __construct(
        private readonly Subscriber $subscriber,
    ) {
    }

    public function renderDefault(): void
    {
        $this->setLayout(false);
        if (! $this->isAjax()) {
            return;
        }

        $this->sendJson(
            $this->subscriber->subscribe($this->topics, $this->hub),
        );
    }
}
