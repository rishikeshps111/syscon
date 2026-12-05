<?php

namespace Tests\Integration;

use App\Models\TripSheetEntry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TripAssignmentTestCase;

class VehicleDashboardOdometerHistoryTest extends TripAssignmentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('trip_sheet_entries', function (Blueprint $table): void {
            $table->timestamp('initial_verification_at')->nullable();
            $table->timestamp('final_verification_at')->nullable();
        });
        Schema::create('trip_sheet_entry_dors', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('trip_sheet_entry_id');
            $table->decimal('odometer_start_reading', 12, 2)->nullable();
            $table->decimal('odometer_end_reading', 12, 2)->nullable();
            $table->timestamps();
        });
        config(['services.openai.api_key' => 'test-key', 'services.openai.vision_model' => 'test-model']);
        Http::preventStrayRequests();
        $this->entry->update(['vehicle_id' => 7]);
    }

    private function scan(float $odometer, array $extra = [], string $type = 'start')
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed',
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode([
                'odometer' => $odometer, 'battery_percentage' => 70,
                ...($type === 'end' ? ['dp' => 35, 'vp' => 1450] : []),
                'odometer_display_type' => 'digital',
            ])]]]],
        ])]);

        return $this->postJson('/api/v1/read-vehicle-dashboard-image', [
            'photo' => UploadedFile::fake()->image('dashboard.png'), 'type' => $type,
        ] + $extra);
    }

    public function test_warns_when_odometer_is_below_latest_verified_vehicle_reading(): void
    {
        $older = TripSheetEntry::create(['trip_sheet_id' => $this->entry->trip_sheet_id, 'vehicle_id' => 7,
            'status' => 'verification_completed', 'initial_verification_at' => now()->subHours(3),
            'final_verification_at' => now()->subHours(2)]);
        $older->dor()->create(['odometer_start_reading' => 900, 'odometer_end_reading' => 1200]);
        $this->scan(1150, ['trip_id' => $this->entry->id])->assertOk()
            ->assertJsonPath('odometer', 1150)
            ->assertJsonPath('warnings.0.field', 'odometer')
            ->assertJsonPath('warnings.0.previous_value', 1200)
            ->assertJsonPath('warnings.0.previous_trip_id', $older->id);
    }

    public function test_equal_or_higher_odometer_has_no_warning_and_unverified_readings_are_ignored(): void
    {
        $older = TripSheetEntry::create(['trip_sheet_id' => $this->entry->trip_sheet_id, 'vehicle_id' => 7,
            'status' => 'initial_verification_completed', 'initial_verification_at' => now()->subHour()]);
        $older->dor()->create(['odometer_start_reading' => 1200]);
        $unverified = TripSheetEntry::create(['trip_sheet_id' => $this->entry->trip_sheet_id, 'vehicle_id' => 7, 'status' => 'pending']);
        $unverified->dor()->create(['odometer_start_reading' => 5000]);
        $this->scan(1200, ['trip_id' => $this->entry->id])->assertOk()->assertJsonPath('warnings', []);
        $this->scan(1300, ['trip_id' => $this->entry->id])->assertOk()->assertJsonPath('warnings', []);
    }

    public function test_no_history_or_trip_id_keeps_photo_reading(): void
    {
        $this->scan(1000, ['trip_id' => $this->entry->id])->assertOk()->assertJsonPath('warnings', []);
        $this->scan(1000)->assertOk()->assertJsonMissingPath('warnings');
    }

    public function test_end_scan_uses_the_same_trips_verified_start_reading(): void
    {
        $this->entry->update(['status' => 'initial_verification_completed',
            'initial_verification_at' => now()->subHour()]);
        $this->entry->dor()->create(['odometer_start_reading' => 1250]);

        $this->scan(1200, ['trip_id' => $this->entry->id], 'end')->assertOk()
            ->assertJsonPath('warnings.0.previous_value', 1250)
            ->assertJsonPath('warnings.0.previous_trip_id', $this->entry->id);
    }

    public function test_trip_history_requires_authorized_depot(): void
    {
        $this->supervisor->supervisorProfile->update(['depot_id' => 2]);
        $this->scan(1000, ['trip_id' => $this->entry->id])->assertForbidden();
        Http::assertNothingSent();
    }
}
