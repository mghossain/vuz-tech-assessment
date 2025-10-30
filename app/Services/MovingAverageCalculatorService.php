<?php

namespace App\Services;

class MovingAverageCalculatorService
{
    public function calculateForBatch(array $visitorData, int $windowSize, int $startIndex): array
    {
        $movingAverages = [];

        foreach ($visitorData as $index => $visitors) {
            $actualIndex = $startIndex + $index;

            if ($this->shouldUseCumulativeAverage($actualIndex, $windowSize)) {
                $movingAverages[] = $this->calculateCumulativeAverage($visitorData, $index);
            } else {
                $movingAverages[] = $this->calculateSlidingWindowAverage($visitorData, $index, $windowSize);
            }
        }

        return $movingAverages;
    }

    private function calculateCumulativeAverage(array $data, int $currentIndex): float
    {
        $sum = 0;
        $count = 0;

        for ($i = 0; $i <= $currentIndex; $i++) {
            $sum += $this->normalizeVisitorValue($data[$i]);
            $count++;
        }

        return $count > 0 ? round($sum / $count, 2) : 0;
    }

    private function calculateSlidingWindowAverage(array $data, int $currentIndex, int $windowSize): float
    {
        $sum = 0;
        $startIndex = max(0, $currentIndex - $windowSize + 1);

        for ($i = $startIndex; $i <= $currentIndex; $i++) {
            $sum += $this->normalizeVisitorValue($data[$i]);
        }

        return round($sum / $windowSize, 2);
    }

    private function normalizeVisitorValue(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        return 0.0;
    }

    public function prepareDataForCalculation(array $rowsData, int $windowSize): array
    {
        $visitorValues = array_map(fn ($row) => $row['visitors'] ?? 0, $rowsData);

        return $this->calculateForBatch($visitorValues, $windowSize, 0);
    }

    private function shouldUseCumulativeAverage(int $actualIndex, int $windowSize): bool
    {
        return $actualIndex < $windowSize - 1;
    }
}
