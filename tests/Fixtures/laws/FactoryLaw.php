<?php

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Eloquent\Model;
use Lexlegis\Gen;
use Lexlegis\Laravel\Law;

final class Person extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'people';

    protected static function newFactory(): PersonFactory
    {
        return PersonFactory::new();
    }
}

final class PersonFactory extends Factory
{
    protected $model = Person::class;

    public function definition(): array
    {
        // Two unique values for the two models of a run, so a second run fails if the first one is remembered.
        return ['name' => fake()->name(), 'code' => $this->faker->unique()->numberBetween(1, 2)];
    }
}

/** Prints the fake data and the steps. SCENARIO=fail fails for some fake data only, NO_FACTORY uses none. */
final class FactoryLaw extends Law
{
    private bool $unlucky = false;

    private string $data = '';

    private int $total = 0;

    protected function runs(): int
    {
        return 30;
    }

    protected function maxActions(): int
    {
        return 5;
    }

    protected function given(): void
    {
        if (getenv('NO_FACTORY')) {
            return;
        }

        // A Faker generator of an earlier run that is destroyed now would reseed mt_rand at random.
        gc_collect_cycles();

        $person = Person::factory()->create();
        $second = Person::factory()->sequence(static fn (Sequence $s) => ['code' => 10 + $s->index])->create();
        $this->assertSame(10, (int) $second->code);
        fake()->unique()->numberBetween(1, 1);
        $this->unlucky = fake()->numberBetween(0, 3) === 0;
        $this->data = "{$person->name}|{$second->name}|" . fake()->email() . '|' . fake()->randomElement(range(1, 1000));
        fwrite(STDOUT, "DATA:{$this->data};\n");
    }

    protected function actions(): array
    {
        return [$this->action('add', ['n' => Gen::int(1, 100)], function (int $n) {
            $this->total += $n;
            fwrite(STDOUT, "STEP:{$n};\n");
        })];
    }

    protected function check(): void
    {
        $this->assertGreaterThanOrEqual(0, $this->total);

        if (getenv('SCENARIO') === 'fail' && $this->unlucky && $this->total > 0) {
            fwrite(STDOUT, "FAILED;\n");
            $this->fail("unlucky {$this->data}");
        }
    }
}
