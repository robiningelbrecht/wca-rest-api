<?php

namespace App\Domain\Person\BuildPersonApi;

use App\Domain\FileWriter;
use App\Domain\Person\PersonRepository;
use App\Infrastructure\Attribute\AsCommandHandler;
use App\Infrastructure\CQRS\CommandHandler\CommandHandler;
use App\Infrastructure\CQRS\DomainCommand;
use App\Infrastructure\Overview\Pagination;
use App\Infrastructure\Serialization\Json;

#[AsCommandHandler]
readonly class BuildPersonApiCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonRepository $personRepository,
        private FileWriter $apiFileWriter,
    ) {
    }

    public function handle(DomainCommand $command): void
    {
        assert($command instanceof BuildPersonApi);

        $progressBar = $command->getProgressBar();
        $progressBar->start();

        $total = $this->personRepository->count();
        $progressBar->setMaxSteps($total);

        $pagination = Pagination::default();
        $lastId = null;
        do {
            $overview = $this->personRepository->findOneBy(
                pagination: $pagination,
                total: $total,
                afterId: $lastId,
            );

            if (1 === $pagination->getPageNumber()) {
                $this->apiFileWriter->write('persons', Json::encode($overview));
            }

            $this->apiFileWriter->writeWithPagination(
                'persons',
                $pagination,
                Json::encode($overview)
            );

            /** @var \App\Domain\Person\Person $item */
            foreach ($overview->getItems() as $item) {
                $this->apiFileWriter->write('persons/'.$item->getId(), Json::encode($item));
                $progressBar->advance();
                $lastId = $item->getId();
            }

            $pagination = $pagination->next();
        } while (($pagination->getPageNumber() - 1) * $pagination->getPageSize() < $total);
        $progressBar->finish();
    }
}
