<?php

namespace App\Domain\Person;

use App\Domain\Competition\Championship\ChampionshipRepository;
use App\Domain\Competition\CompetitionRepository;
use App\Domain\Continent\Country\Iso2Code;
use App\Domain\Rank\RankRepository;
use App\Domain\Result\ResultRepository;
use App\Infrastructure\Overview\Overview;
use App\Infrastructure\Overview\Pagination;
use Doctrine\DBAL\Connection;

readonly class PersonRepository
{
    public function __construct(
        private Connection $connection,
        private RankRepository $rankRepository,
        private CompetitionRepository $competitionRepository,
        private ChampionshipRepository $championshipRepository,
        private ResultRepository $resultRepository,
    ) {
    }

    public function count(): int
    {
        return (int) $this->connection->executeQuery(
            'SELECT COUNT(*) FROM persons p INNER JOIN countries c ON p.country_id = c.id WHERE sub_id = 1'
        )->fetchOne();
    }

    public function findOneBy(
        Pagination $pagination,
        int $total,
        ?string $afterId,
    ): Overview {
        $queryBuilder = $this->connection->createQueryBuilder();

        $queryBuilder->select('p.*, c.iso2')
            ->from('persons', 'p')
            ->innerJoin('p', 'countries', 'c', 'p.country_id = c.id')
            ->setMaxResults($pagination->getLimit())
            ->andWhere('sub_id = 1')
            ->addOrderBy('wca_id', 'ASC');

        if (null !== $afterId) {
            $queryBuilder->andWhere('wca_id > :afterId')
                ->setParameter('afterId', $afterId);
        }

        $results = $queryBuilder->executeQuery()->fetchAllAssociative();

        if (0 === count($results)) {
            return Overview::empty(Pagination::default());
        }

        $overview = Overview::empty(
            count($results) == $pagination->getPageSize() ? $pagination : $pagination::fromPageNumberAndSize(
                $pagination->getPageNumber(),
                count($results)
            ),
            $total
        );

        $personIds = array_column($results, 'wca_id');
        $competitionIdsMap = [];
        $ranksMap = [];
        $resultsMap = [];
        $championshipIdsMap = [];

        foreach (array_chunk($personIds, 50) as $chunk) {
            $competitionIdsMap += $this->competitionRepository->findCompetitionIdsByPersons($chunk);
            $ranksMap += $this->rankRepository->findByPersons($chunk);
            $resultsMap += $this->resultRepository->findByPersons($chunk);
            $championshipIdsMap += $this->championshipRepository->findChampionshipIdsByPersons($chunk);
        }

        foreach ($results as $result) {
            $wcaId = $result['wca_id'];
            $overview->addItem(Person::fromState(
                id: $wcaId,
                name: $result['name'],
                country: Iso2Code::fromString($result['iso2']),
                competitionIds: $competitionIdsMap[$wcaId] ?? [],
                ranks: $ranksMap[$wcaId] ?? [],
                results: $resultsMap[$wcaId] ?? [],
                championshipIds: $championshipIdsMap[$wcaId] ?? [],
            ));
        }

        return $overview;
    }
}
