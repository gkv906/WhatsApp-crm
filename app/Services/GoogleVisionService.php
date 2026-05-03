<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Models\Business;
use App\Models\Product;

class GoogleVisionService
{
    /**
     * Sends an image to Google Cloud Vision API for Product Search
     * 
     * @param string $imageUrl Publicly accessible URL of the image
     * @param Business $business To fetch correct settings
     */
    public function searchProductByImage($imageUrl, Business $business)
    {
        // Fetch AI Settings for the business
        $settings = \DB::table('ai_agent_settings')->where('business_id', $business->id)->first();
        
        // Ensure settings exist and Vision API is configured
        // Note: For a real app, these keys might be global or tenant-specific
        $apiKey = env('GOOGLE_CLOUD_VISION_API_KEY'); 
        $projectId = env('GOOGLE_PROJECT_ID');
        $location = 'us-east1';
        $productSetId = 'catalog_' . str_replace('-', '_', $business->id); // Example: unique set per tenant

        if (!$apiKey) {
            Log::warning('Google Cloud Vision API Key not configured.');
            return ['error' => 'Vision API not configured.'];
        }

        // Endpoint for Vision API Product Search
        $url = "https://vision.googleapis.com/v1/images:annotate?key={$apiKey}";

        $payload = [
            'requests' => [
                [
                    'image' => [
                        'source' => [
                            'imageUri' => $imageUrl
                        ]
                    ],
                    'features' => [
                        [
                            'type' => 'PRODUCT_SEARCH',
                            'maxResults' => 5
                        ]
                    ],
                    'imageContext' => [
                        'productSearchParams' => [
                            'productSet' => "projects/{$projectId}/locations/{$location}/productSets/{$productSetId}",
                            'productCategories' => [
                                'apparel-v2', // Good for fashion/sarees
                            ]
                        ]
                    ]
                ]
            ]
        ];

        try {
            $response = Http::post($url, $payload);

            if ($response->successful()) {
                $results = $response->json('responses.0.productSearchResults.results', []);
                return $this->processVisionResults($results, $business);
            }

            Log::error('Google Vision API Error: ' . $response->body());
            return ['error' => 'Failed to analyze image'];

        } catch (\Exception $e) {
            Log::error('Google Vision Service Exception: ' . $e->getMessage());
            return ['error' => 'Internal server error'];
        }
    }

    /**
     * Map Vision API results back to our local Database Products
     */
    private function processVisionResults($visionResults, Business $business)
    {
        $matches = [];
        
        foreach ($visionResults as $result) {
            // Google Vision returns a product 'name' like projects/.../products/{product_id}
            // We assume we created the product in Google with an ID matching our DB Product ID or SKU
            $visionProductName = $result['product']['name'] ?? '';
            $score = $result['score'] ?? 0;
            
            // Extract the actual product ID from the fully qualified name
            $parts = explode('/', $visionProductName);
            $localProductId = end($parts);
            
            if ($localProductId && $score > 0.6) { // Minimum confidence
                $product = Product::where('business_id', $business->id)
                                  ->where(function($q) use ($localProductId) {
                                      $q->where('id', $localProductId)
                                        ->orWhere('sku', $localProductId);
                                  })
                                  ->first();
                                  
                if ($product) {
                    $matches[] = [
                        'product' => $product,
                        'confidence' => $score
                    ];
                }
            }
        }
        
        return $matches;
    }
}
