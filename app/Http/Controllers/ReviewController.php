<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\ReviewVote;
use App\Models\ReviewComment;
use App\Models\ReviewMedia;
use App\Models\ReviewFlag;
use App\Models\CommentLike;
use App\Models\Provider;
use App\Models\PointEvent;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReviewController extends Controller
{
    protected $pointsService;

    public function __construct(PointsService $pointsService)
    {
        $this->pointsService = $pointsService;
    }

    public function index(Request $request)
    {
        $query = Review::with(['user', 'provider', 'votes', 'media'])
            ->where('status', 'published')
            ->where('is_hidden', false); // Hide flagged reviews from public view

        // Filter by provider
        if ($request->has('provider_id')) {
            $query->where('provider_id', $request->get('provider_id'));
        }

        // Filter by user
        if ($request->has('user_id')) {
            $query->where('user_id', $request->get('user_id'));
        }

        // Sort options
        $sort = $request->get('sort', 'recent');
        switch ($sort) {
            case 'trending':
                // Sort by recent activity and vote count
                $query->withCount(['votes', 'likes'])
                    ->orderBy('votes_count', 'desc')
                    ->orderBy('created_at', 'desc');
                break;
            case 'top':
                $query->withCount('votes')
                    ->orderByRaw('(SELECT COUNT(*) FROM review_votes WHERE review_votes.review_id = reviews.id AND vote = "slayed") DESC');
                break;
            case 'recent':
            default:
                $query->orderBy('created_at', 'desc');
        }

        $reviews = $query->paginate($request->get('per_page', 10));

        // Add computed fields
        $reviews->getCollection()->transform(function ($review) {
            $review->slayed_votes = $review->getSlayedVotesCount();
            $review->played_votes = $review->getPlayedVotesCount();
            $review->vote_percentage = $review->getVotePercentage();
            $review->likes_count = $review->getLikesCount();
            $review->comments_count = $review->getCommentsCount();
            $review->average_rating = $review->getAverageRating();
            return $review;
        });

        return response()->json([
            'success' => true,
            'data' => $reviews
        ]);
    }

    public function show($id)
    {
        $review = Review::with(['user', 'provider', 'votes', 'likes', 'comments.user', 'media'])
            ->where('status', '!=', 'deleted') // Don't show deleted reviews
            ->findOrFail($id);

        // If review is hidden, only show to owner or CEO
        if ($review->is_hidden) {
            $user = auth()->user();
            if (!$user || ($user->id !== $review->user_id && $user->role !== 'ceo')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Review not found'
                ], 404);
            }
        }

        $review->slayed_votes = $review->getSlayedVotesCount();
        $review->played_votes = $review->getPlayedVotesCount();
        $review->vote_percentage = $review->getVotePercentage();
        $review->likes_count = $review->getLikesCount();
        $review->comments_count = $review->getCommentsCount();
        $review->average_rating = $review->getAverageRating();

        return response()->json([
            'success' => true,
            'data' => $review
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'provider_id' => 'required|exists:providers,id',
            'body' => 'required|string|min:50|max:1000',
            'service_date' => 'nullable|date|before_or_equal:today',
            'professionalism_rating' => 'nullable|integer|min:1|max:5',
            'quality_rating' => 'nullable|integer|min:1|max:5',
            'value_rating' => 'nullable|integer|min:1|max:5',
            'communication_rating' => 'nullable|integer|min:1|max:5',
            'media_local_uri' => 'nullable|string',
            'is_verified_evidence' => 'boolean'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();

        DB::beginTransaction();
        try {
            // Create review
            $review = Review::create([
                'user_id' => $user->id,
                'provider_id' => $request->provider_id,
                'body' => $request->body,
                'service_date' => $request->service_date,
                'professionalism_rating' => $request->professionalism_rating,
                'quality_rating' => $request->quality_rating,
                'value_rating' => $request->value_rating,
                'communication_rating' => $request->communication_rating,
                'media_local_uri' => $request->media_local_uri,
                'is_verified_evidence' => $request->get('is_verified_evidence', false),
                'status' => 'published'
            ]);

            // Update user and provider counts
            $user->increment('reviews_count');
            Provider::where('id', $request->provider_id)->increment('reviews_count');

            // Award points
            $pointsAction = $request->get('is_verified_evidence') 
                ? PointEvent::ACTION_REVIEW_VERIFIED 
                : PointEvent::ACTION_REVIEW_SUBMIT;
            
            $this->pointsService->awardPoints($user, $pointsAction, [
                'review_id' => $review->id
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $review->load(['user', 'provider']),
                'message' => 'Review created successfully'
            ], 201);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create review'
            ], 500);
        }
    }

    public function vote(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'vote' => 'required|in:slayed,played'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid vote',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $review = Review::findOrFail($id);

        // Check if user already voted
        $existingVote = ReviewVote::where('review_id', $id)
            ->where('user_id', $user->id)
            ->first();

        if ($existingVote) {
            // Update existing vote
            $existingVote->update(['vote' => $request->vote]);
        } else {
            // Create new vote
            ReviewVote::create([
                'review_id' => $id,
                'user_id' => $user->id,
                'vote' => $request->vote
            ]);

            // Award interaction points
            $this->pointsService->awardPoints($user, PointEvent::ACTION_INTERACTION, [
                'review_id' => $id,
                'action' => 'vote'
            ]);
        }

        // Update provider rating cache
        $review->provider->updateRatingCache();

        return response()->json([
            'success' => true,
            'message' => 'Vote recorded successfully'
        ]);
    }

    public function like(Request $request, $id)
    {
        $user = auth()->user();
        $review = Review::findOrFail($id);

        // Check if already liked
        if ($review->likes()->where('user_id', $user->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Review already liked'
            ], 409);
        }

        $review->likes()->attach($user->id);

        // Award points for like
        $this->pointsService->awardPoints($user, PointEvent::ACTION_LIKE, [
            'review_id' => $id
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Review liked successfully'
        ]);
    }

    public function unlike(Request $request, $id)
    {
        $user = auth()->user();
        $review = Review::findOrFail($id);

        $review->likes()->detach($user->id);

        return response()->json([
            'success' => true,
            'message' => 'Review unliked successfully'
        ]);
    }

    public function comment(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'body' => 'required|string|max:500'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $review = Review::findOrFail($id);

        $comment = ReviewComment::create([
            'user_id' => $user->id,
            'review_id' => $id,
            'body' => $request->body
        ]);

        // Award points for comment
        $this->pointsService->awardPoints($user, PointEvent::ACTION_COMMENT, [
            'review_id' => $id,
            'comment_id' => $comment->id
        ]);

        return response()->json([
            'success' => true,
            'data' => $comment->load('user'),
            'message' => 'Comment added successfully'
        ], 201);
    }

    /**
     * Get paginated comments for a review
     */
    public function getComments(Request $request, $reviewId)
    {
        $review = Review::findOrFail($reviewId);
        $user = auth()->user(); // This can be null for unauthenticated users

        $comments = ReviewComment::where('review_id', $reviewId)
            ->with(['user:id,name,avatar_url'])
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));

        // Add computed fields for each comment
        $comments->getCollection()->transform(function ($comment) use ($user) {
            $comment->is_liked = $user ? $comment->isLikedBy($user->id) : false;
            return $comment;
        });

        return response()->json([
            'success' => true,
            'data' => $comments->items(),
            'current_page' => $comments->currentPage(),
            'total' => $comments->total(),
            'per_page' => $comments->perPage(),
            'last_page' => $comments->lastPage()
        ]);
    }

    /**
     * Update a comment (user can only edit their own comments)
     */
    public function updateComment(Request $request, $commentId)
    {
        $validator = Validator::make($request->all(), [
            'body' => 'required|string|max:500'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $comment = ReviewComment::findOrFail($commentId);

        // Check if user owns this comment
        if ($comment->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to edit this comment'
            ], 403);
        }

        $comment->update([
            'body' => $request->body
        ]);

        return response()->json([
            'success' => true,
            'data' => $comment->load('user'),
            'message' => 'Comment updated successfully'
        ]);
    }

    /**
     * Delete a comment (user can only delete their own comments)
     */
    public function deleteComment($commentId)
    {
        $user = auth()->user();
        $comment = ReviewComment::findOrFail($commentId);

        // Check if user owns this comment
        if ($comment->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete this comment'
            ], 403);
        }

        // Soft delete by updating the body
        $comment->update([
            'body' => '[Comment deleted by user]'
        ]);

        // Or use actual soft delete if you prefer
        // $comment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Comment deleted successfully'
        ]);
    }

    /**
     * Like a comment
     */
    public function likeComment($commentId)
    {
        $user = auth()->user();
        $comment = ReviewComment::findOrFail($commentId);

        // Check if already liked
        $existingLike = CommentLike::where('comment_id', $commentId)
            ->where('user_id', $user->id)
            ->first();

        if ($existingLike) {
            return response()->json([
                'success' => false,
                'message' => 'Comment already liked'
            ], 409);
        }

        DB::beginTransaction();
        try {
            // Create like record
            CommentLike::create([
                'comment_id' => $commentId,
                'user_id' => $user->id
            ]);

            // Update like count
            $comment->increment('like_count');

            // Award points for interaction
            $this->pointsService->awardPoints($user, PointEvent::ACTION_INTERACTION, [
                'comment_id' => $commentId,
                'action' => 'like_comment'
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Comment liked successfully',
                'like_count' => $comment->fresh()->like_count
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to like comment'
            ], 500);
        }
    }

    /**
     * Unlike a comment
     */
    public function unlikeComment($commentId)
    {
        $user = auth()->user();
        $comment = ReviewComment::findOrFail($commentId);

        // Find the like record
        $like = CommentLike::where('comment_id', $commentId)
            ->where('user_id', $user->id)
            ->first();

        if (!$like) {
            return response()->json([
                'success' => false,
                'message' => 'Comment not liked'
            ], 409);
        }

        DB::beginTransaction();
        try {
            // Remove like record
            $like->delete();

            // Update like count
            $comment->decrement('like_count');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Comment unliked successfully',
                'like_count' => $comment->fresh()->like_count
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to unlike comment'
            ], 500);
        }
    }

    /**
     * Upload evidence media for a review
     */
    public function uploadEvidence(Request $request, $reviewId)
    {
        $validator = Validator::make($request->all(), [
            'files.*' => 'required|file|max:10240|mimes:jpeg,png,jpg,gif,mp4,mov,pdf', // 10MB max
            'files' => 'array|max:5' // Maximum 5 files per upload
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $review = Review::findOrFail($reviewId);

        // Check if user owns this review
        if ($review->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to upload media for this review'
            ], 403);
        }

        $uploadedMedia = [];
        $totalSize = 0;

        DB::beginTransaction();
        try {
            // Check total existing media size for this review
            $existingSize = ReviewMedia::where('review_id', $reviewId)->sum('file_size');
            
            foreach ($request->file('files') as $index => $file) {
                $fileSize = $file->getSize();
                $totalSize += $fileSize;
                
                // Check 50MB total limit per review
                if (($existingSize + $totalSize) > 52428800) { // 50MB
                    throw new \Exception('Total file size exceeds 50MB limit for this review');
                }

                $originalName = $file->getClientOriginalName();
                $mimeType = $file->getMimeType();
                $extension = $file->getClientOriginalExtension();
                
                // Determine media type
                $type = $this->determineMediaType($mimeType);
                
                // Generate secure filename
                $filename = $this->generateSecureFilename($originalName, $extension);
                
                // Create directory structure
                $reviewDir = "public/reviews/{$reviewId}";
                $evidenceDir = "{$reviewDir}/evidence";
                $thumbsDir = "{$reviewDir}/thumbs";
                
                Storage::makeDirectory($evidenceDir);
                Storage::makeDirectory($thumbsDir);
                
                // Store the file
                $filePath = $file->storeAs($evidenceDir, $filename);
                $url = Storage::url($filePath);
                
                // Generate thumbnail for images
                $thumbnailUrl = null;
                if ($type === 'image') {
                    $thumbnailUrl = $this->generateThumbnail($filePath, $thumbsDir, $filename);
                }
                
                // Get current max order for this review
                $maxOrder = ReviewMedia::where('review_id', $reviewId)->max('order') ?? -1;
                
                // Create media record
                $media = ReviewMedia::create([
                    'review_id' => $reviewId,
                    'type' => $type,
                    'original_name' => $originalName,
                    'file_path' => $filePath,
                    'url' => $url,
                    'thumbnail_url' => $thumbnailUrl,
                    'file_size' => $fileSize,
                    'mime_type' => $mimeType,
                    'order' => $maxOrder + 1,
                    'is_verified' => false
                ]);

                $uploadedMedia[] = $media;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'media' => $uploadedMedia,
                'message' => 'Media uploaded successfully'
            ], 201);

        } catch (\Exception $e) {
            DB::rollback();
            
            // Clean up any uploaded files
            foreach ($uploadedMedia as $media) {
                Storage::delete($media->file_path);
                if ($media->thumbnail_url) {
                    $thumbPath = str_replace('/storage', 'public', parse_url($media->thumbnail_url, PHP_URL_PATH));
                    Storage::delete($thumbPath);
                }
            }
            
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'Failed to upload media'
            ], 500);
        }
    }

    /**
     * Get all media for a review
     */
    public function getReviewMedia($reviewId)
    {
        $review = Review::findOrFail($reviewId);
        
        $media = ReviewMedia::where('review_id', $reviewId)
            ->orderBy('order')
            ->get();

        return response()->json([
            'success' => true,
            'media' => $media
        ]);
    }

    /**
     * Delete a media file
     */
    public function deleteMedia($mediaId)
    {
        $user = auth()->user();
        $media = ReviewMedia::findOrFail($mediaId);
        
        // Check if user owns the review
        if ($media->review->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete this media'
            ], 403);
        }

        DB::beginTransaction();
        try {
            // Delete files from storage
            Storage::delete($media->file_path);
            if ($media->thumbnail_url) {
                $thumbPath = str_replace('/storage', 'public', parse_url($media->thumbnail_url, PHP_URL_PATH));
                Storage::delete($thumbPath);
            }
            
            // Delete database record
            $media->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Media deleted successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete media'
            ], 500);
        }
    }

    /**
     * Reorder media for a review
     */
    public function reorderMedia(Request $request, $reviewId)
    {
        $validator = Validator::make($request->all(), [
            'media_ids' => 'required|array',
            'media_ids.*' => 'integer|exists:review_media,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $review = Review::findOrFail($reviewId);

        // Check if user owns this review
        if ($review->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to reorder media for this review'
            ], 403);
        }

        DB::beginTransaction();
        try {
            foreach ($request->media_ids as $order => $mediaId) {
                ReviewMedia::where('id', $mediaId)
                    ->where('review_id', $reviewId)
                    ->update(['order' => $order]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Media reordered successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to reorder media'
            ], 500);
        }
    }

    /**
     * Helper method to determine media type from MIME type
     */
    private function determineMediaType($mimeType)
    {
        if (str_starts_with($mimeType, 'image/')) {
            return 'image';
        } elseif (str_starts_with($mimeType, 'video/')) {
            return 'video';
        } else {
            return 'document';
        }
    }

    /**
     * Helper method to generate secure filename
     */
    private function generateSecureFilename($originalName, $extension)
    {
        $name = pathinfo($originalName, PATHINFO_FILENAME);
        $safeName = preg_replace('/[^A-Za-z0-9\-_]/', '_', $name);
        $safeName = substr($safeName, 0, 50); // Limit length
        $timestamp = time();
        $random = bin2hex(random_bytes(8));
        
        return "{$safeName}_{$timestamp}_{$random}.{$extension}";
    }

    /**
     * Helper method to generate thumbnail for images
     */
    private function generateThumbnail($filePath, $thumbsDir, $filename)
    {
        try {
            $fullPath = Storage::path($filePath);
            $thumbFilename = 'thumb_' . $filename;
            $thumbPath = "{$thumbsDir}/{$thumbFilename}";
            $thumbFullPath = Storage::path($thumbPath);
            
            // Ensure thumbs directory exists
            Storage::makeDirectory($thumbsDir);
            
            // Simple thumbnail generation using GD
            $imageInfo = getimagesize($fullPath);
            if ($imageInfo === false) {
                return null;
            }
            
            $sourceWidth = $imageInfo[0];
            $sourceHeight = $imageInfo[1];
            $sourceType = $imageInfo[2];
            
            // Calculate thumbnail dimensions (max 300x300, maintain aspect ratio)
            $maxSize = 300;
            if ($sourceWidth > $sourceHeight) {
                $thumbWidth = $maxSize;
                $thumbHeight = intval($sourceHeight * $maxSize / $sourceWidth);
            } else {
                $thumbHeight = $maxSize;
                $thumbWidth = intval($sourceWidth * $maxSize / $sourceHeight);
            }
            
            // Create source image
            switch ($sourceType) {
                case IMAGETYPE_JPEG:
                    $sourceImage = imagecreatefromjpeg($fullPath);
                    break;
                case IMAGETYPE_PNG:
                    $sourceImage = imagecreatefrompng($fullPath);
                    break;
                case IMAGETYPE_GIF:
                    $sourceImage = imagecreatefromgif($fullPath);
                    break;
                default:
                    return null;
            }
            
            if ($sourceImage === false) {
                return null;
            }
            
            // Create thumbnail
            $thumbImage = imagecreatetruecolor($thumbWidth, $thumbHeight);
            
            // Preserve transparency for PNG/GIF
            if ($sourceType == IMAGETYPE_PNG || $sourceType == IMAGETYPE_GIF) {
                imagealphablending($thumbImage, false);
                imagesavealpha($thumbImage, true);
                $transparent = imagecolorallocatealpha($thumbImage, 255, 255, 255, 127);
                imagefilledrectangle($thumbImage, 0, 0, $thumbWidth, $thumbHeight, $transparent);
            }
            
            // Resize image
            imagecopyresampled($thumbImage, $sourceImage, 0, 0, 0, 0, 
                             $thumbWidth, $thumbHeight, $sourceWidth, $sourceHeight);
            
            // Save thumbnail
            switch ($sourceType) {
                case IMAGETYPE_JPEG:
                    imagejpeg($thumbImage, $thumbFullPath, 85);
                    break;
                case IMAGETYPE_PNG:
                    imagepng($thumbImage, $thumbFullPath, 8);
                    break;
                case IMAGETYPE_GIF:
                    imagegif($thumbImage, $thumbFullPath);
                    break;
            }
            
            // Clean up
            imagedestroy($sourceImage);
            imagedestroy($thumbImage);
            
            return Storage::url($thumbPath);
            
        } catch (\Exception $e) {
            // If thumbnail generation fails, return null
            return null;
        }
    }

    /**
     * Update a review (user can only edit their own reviews)
     */
    public function updateReview(Request $request, $reviewId)
    {
        $validator = Validator::make($request->all(), [
            'body' => 'string|min:50|max:1000',
            'professionalism_rating' => 'nullable|integer|min:1|max:5',
            'quality_rating' => 'nullable|integer|min:1|max:5',
            'value_rating' => 'nullable|integer|min:1|max:5',
            'communication_rating' => 'nullable|integer|min:1|max:5',
            'edit_reason' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $review = Review::findOrFail($reviewId);

        // Check if user owns this review
        if ($review->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to edit this review'
            ], 403);
        }

        // Check if review can be edited (not if heavily flagged)
        if ($review->flag_count >= 5) {
            return response()->json([
                'success' => false,
                'message' => 'Review cannot be edited due to moderation flags'
            ], 403);
        }

        DB::beginTransaction();
        try {
            $updateData = array_filter($request->only([
                'body', 'professionalism_rating', 'quality_rating', 
                'value_rating', 'communication_rating', 'edit_reason'
            ]));
            
            $updateData['last_edited_at'] = now();
            
            $review->update($updateData);

            // Update provider rating cache if ratings changed
            $ratingFields = ['professionalism_rating', 'quality_rating', 'value_rating', 'communication_rating'];
            if (array_intersect($ratingFields, array_keys($updateData))) {
                $review->provider->updateRatingCache();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $review->fresh()->load(['user', 'provider']),
                'message' => 'Review updated successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update review'
            ], 500);
        }
    }

    /**
     * Flag a review for moderation
     */
    public function flagReview(Request $request, $reviewId)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|in:spam,inappropriate,fake,harassment,other',
            'description' => 'nullable|string|max:500'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $review = Review::findOrFail($reviewId);

        // Check if user already flagged this review
        $existingFlag = ReviewFlag::where('review_id', $reviewId)
            ->where('user_id', $user->id)
            ->first();

        if ($existingFlag) {
            return response()->json([
                'success' => false,
                'message' => 'You have already flagged this review'
            ], 409);
        }

        // Users cannot flag their own reviews
        if ($review->user_id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot flag your own review'
            ], 403);
        }

        DB::beginTransaction();
        try {
            // Create flag record
            ReviewFlag::create([
                'review_id' => $reviewId,
                'user_id' => $user->id,
                'reason' => $request->reason,
                'description' => $request->description,
                'status' => 'pending'
            ]);

            // Increment flag count
            $review->increment('flag_count');

            // Auto-hide if multiple flags (3 or more)
            if ($review->fresh()->flag_count >= 3) {
                $review->update(['is_hidden' => true]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Review flagged for moderation successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to flag review'
            ], 500);
        }
    }

    /**
     * Get review analytics for admin dashboard
     */
    public function getReviewAnalytics(Request $request)
    {
        $timeframe = $request->get('timeframe', '30'); // days

        try {
            // Total reviews
            $totalReviews = Review::count();
            
            // Reviews this period
            $reviewsThisPeriod = Review::where('created_at', '>=', now()->subDays($timeframe))->count();
            
            // Average rating
            $avgRating = Review::selectRaw('
                AVG((COALESCE(professionalism_rating, 0) + 
                     COALESCE(quality_rating, 0) + 
                     COALESCE(value_rating, 0) + 
                     COALESCE(communication_rating, 0)) / 
                    CASE WHEN (professionalism_rating IS NOT NULL) + 
                              (quality_rating IS NOT NULL) + 
                              (value_rating IS NOT NULL) + 
                              (communication_rating IS NOT NULL) > 0 
                         THEN (professionalism_rating IS NOT NULL) + 
                              (quality_rating IS NOT NULL) + 
                              (value_rating IS NOT NULL) + 
                              (communication_rating IS NOT NULL) 
                         ELSE 1 END
                ) as avg_rating
            ')->value('avg_rating');

            // Engagement rate (reviews with votes or comments)
            $engagedReviews = Review::whereHas('votes')
                ->orWhereHas('comments')
                ->count();
            $engagementRate = $totalReviews > 0 ? round($engagedReviews / $totalReviews, 2) : 0;

            // Top categories (based on provider service types)
            $topCategories = DB::table('reviews')
                ->join('providers', 'reviews.provider_id', '=', 'providers.id')
                ->select('providers.service_type as name', DB::raw('COUNT(*) as count'))
                ->groupBy('providers.service_type')
                ->orderBy('count', 'desc')
                ->limit(10)
                ->get();

            // Monthly trends (last 6 months)
            $monthlyTrends = DB::table('reviews')
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count")
                ->where('created_at', '>=', now()->subMonths(6))
                ->groupBy('month')
                ->orderBy('month')
                ->get();

            // Flagged reviews count
            $flaggedReviews = Review::where('flag_count', '>', 0)->count();
            
            // Hidden reviews count
            $hiddenReviews = Review::where('is_hidden', true)->count();

            // Verified reviews count
            $verifiedReviews = Review::where('is_verified', true)->count();

            return response()->json([
                'success' => true,
                'analytics' => [
                    'total_reviews' => $totalReviews,
                    'reviews_this_period' => $reviewsThisPeriod,
                    'average_rating' => round($avgRating, 1),
                    'engagement_rate' => $engagementRate,
                    'flagged_reviews' => $flaggedReviews,
                    'hidden_reviews' => $hiddenReviews,
                    'verified_reviews' => $verifiedReviews,
                    'top_categories' => $topCategories,
                    'monthly_trends' => $monthlyTrends
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve analytics'
            ], 500);
        }
    }

    /**
     * Get review trends for admin dashboard
     */
    public function getReviewTrends(Request $request)
    {
        try {
            // Weekly review trends (last 8 weeks)
            $weeklyTrends = DB::table('reviews')
                ->selectRaw("YEARWEEK(created_at) as week, COUNT(*) as count")
                ->where('created_at', '>=', now()->subWeeks(8))
                ->groupBy('week')
                ->orderBy('week')
                ->get();

            // Popular providers (most reviewed)
            $popularProviders = DB::table('reviews')
                ->join('providers', 'reviews.provider_id', '=', 'providers.id')
                ->select('providers.name', 'providers.id', DB::raw('COUNT(*) as review_count'))
                ->groupBy('providers.id', 'providers.name')
                ->orderBy('review_count', 'desc')
                ->limit(10)
                ->get();

            // User engagement patterns (reviews per user)
            $userEngagement = DB::table('reviews')
                ->selectRaw('user_id, COUNT(*) as review_count')
                ->groupBy('user_id')
                ->havingRaw('COUNT(*) >= 5')
                ->orderBy('review_count', 'desc')
                ->limit(10)
                ->get();

            // Review quality indicators
            $qualityIndicators = [
                'with_ratings' => Review::whereNotNull('professionalism_rating')->count(),
                'with_media' => Review::where('is_verified_evidence', true)->count(),
                'completion_rate' => Review::whereNotNull('service_date')->count(),
            ];

            return response()->json([
                'success' => true,
                'trends' => [
                    'weekly_trends' => $weeklyTrends,
                    'popular_providers' => $popularProviders,
                    'user_engagement' => $userEngagement,
                    'quality_indicators' => $qualityIndicators
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve trends'
            ], 500);
        }
    }

    /**
     * Get reported/flagged reviews for admin moderation
     */
    public function getReportedReviews(Request $request)
    {
        $perPage = $request->get('per_page', 20);
        $status = $request->get('status', 'pending');

        try {
            $query = Review::with(['user:id,name', 'flags.user:id,name'])
                ->where('flag_count', '>', 0);

            if ($status !== 'all') {
                $query->whereHas('flags', function($q) use ($status) {
                    $q->where('status', $status);
                });
            }

            $flaggedReviews = $query->orderBy('flag_count', 'desc')
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);

            // Transform data to include flag details
            $flaggedReviews->getCollection()->transform(function ($review) {
                $review->flags_summary = $review->flags->groupBy('reason')->map(function ($flags) {
                    return [
                        'count' => $flags->count(),
                        'latest' => $flags->sortByDesc('created_at')->first()
                    ];
                });
                return $review;
            });

            return response()->json([
                'success' => true,
                'data' => $flaggedReviews->items(),
                'current_page' => $flaggedReviews->currentPage(),
                'total' => $flaggedReviews->total(),
                'per_page' => $flaggedReviews->perPage(),
                'last_page' => $flaggedReviews->lastPage()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve flagged reviews'
            ], 500);
        }
    }

    /**
     * Moderate a flagged review (admin action)
     */
    public function moderateReview(Request $request, $reviewId)
    {
        $validator = Validator::make($request->all(), [
            'action' => 'required|string|in:approve,reject,delete',
            'reason' => 'nullable|string|max:500'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $admin = auth()->user();
        $review = Review::findOrFail($reviewId);
        $action = $request->action;

        DB::beginTransaction();
        try {
            switch ($action) {
                case 'approve':
                    // Mark review as verified and unhide
                    $review->update([
                        'is_verified' => true,
                        'is_hidden' => false
                    ]);
                    
                    // Mark all flags as reviewed
                    ReviewFlag::where('review_id', $reviewId)
                        ->where('status', 'pending')
                        ->update([
                            'status' => 'dismissed',
                            'reviewed_at' => now(),
                            'reviewed_by' => $admin->id
                        ]);
                    break;

                case 'reject':
                    // Hide review but don't delete
                    $review->update(['is_hidden' => true]);
                    
                    // Mark flags as reviewed
                    ReviewFlag::where('review_id', $reviewId)
                        ->where('status', 'pending')
                        ->update([
                            'status' => 'reviewed',
                            'reviewed_at' => now(),
                            'reviewed_by' => $admin->id
                        ]);
                    break;

                case 'delete':
                    // Soft delete by updating status
                    $review->update(['status' => 'deleted']);
                    
                    // Mark flags as reviewed
                    ReviewFlag::where('review_id', $reviewId)
                        ->where('status', 'pending')
                        ->update([
                            'status' => 'reviewed',
                            'reviewed_at' => now(),
                            'reviewed_by' => $admin->id
                        ]);
                    break;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Review {$action}d successfully"
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to moderate review'
            ], 500);
        }
    }

    /**
     * Verify a review (admin action)
     */
    public function verifyReview(Request $request, $reviewId)
    {
        $review = Review::findOrFail($reviewId);

        DB::beginTransaction();
        try {
            $review->update(['is_verified' => true]);

            // Award bonus points to user for verified review
            $this->pointsService->awardPoints($review->user, PointEvent::ACTION_REVIEW_VERIFIED, [
                'review_id' => $reviewId,
                'verified_by_admin' => true
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Review verified successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'success' => false,
                'message' => 'Failed to verify review'
            ], 500);
        }
    }

    /**
     * Report fake review (user action)
     */
    public function reportFakeReview(Request $request, $reviewId)
    {
        $validator = Validator::make($request->all(), [
            'evidence' => 'nullable|string|max:1000',
            'reason' => 'nullable|string|max:500'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // This is essentially the same as flagging with 'fake' reason
        $request->merge(['reason' => 'fake', 'description' => $request->evidence]);
        
        return $this->flagReview($request, $reviewId);
    }
}
