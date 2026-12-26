<?php
// This file is generated. Do not modify it manually.
return array(
	'browse' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/browse',
		'title' => 'Browse Recipes',
		'category' => 'cooked',
		'description' => 'Show all recipes in a grid, with a search box and filters.',
		'keywords' => array(
			'cooked',
			'recipes',
			'grid',
			'archive'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'category' => array(
				'type' => 'number'
			),
			'sort' => array(
				'type' => 'string',
				'enum' => array(
					'',
					'date_desc',
					'date_asc',
					'title_asc',
					'title_desc'
				),
				'default' => ''
			),
			'show' => array(
				'type' => 'number',
				'default' => 0
			),
			'columns' => array(
				'type' => 'number',
				'default' => 3
			),
			'showSearch' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showFilters' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showSorting' => array(
				'type' => 'boolean',
				'default' => true
			),
			'inlineFilters' => array(
				'type' => 'boolean',
				'default' => false
			),
			'compact' => array(
				'type' => 'boolean',
				'default' => false
			),
			'showExcerpt' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showPagination' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'categories' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/categories',
		'title' => 'Recipe Categories',
		'category' => 'cooked',
		'description' => 'Show the recipe categories as cards or as a list.',
		'keywords' => array(
			'cooked',
			'recipes',
			'terms'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'style' => array(
				'type' => 'string',
				'enum' => array(
					'block',
					'list'
				),
				'default' => 'block'
			),
			'childOf' => array(
				'type' => 'number'
			),
			'showEmpty' => array(
				'type' => 'boolean',
				'default' => false
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe',
		'title' => 'Recipe',
		'category' => 'cooked',
		'description' => 'Create a recipe in your post, or show an existing one.',
		'keywords' => array(
			'cooked',
			'food',
			'cooking'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'layout' => array(
				'type' => 'string',
				'default' => ''
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-buttons' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-buttons',
		'title' => 'Recipe Buttons',
		'category' => 'cooked',
		'description' => 'Let readers jump to the recipe in a post or print it.',
		'keywords' => array(
			'cooked',
			'jump',
			'print'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'showJump' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showPrint' => array(
				'type' => 'boolean',
				'default' => true
			),
			'jumpText' => array(
				'type' => 'string',
				'default' => ''
			),
			'printText' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-card' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-card',
		'title' => 'Recipe Card',
		'category' => 'cooked',
		'description' => 'Link to a recipe with its photo, title and excerpt.',
		'keywords' => array(
			'cooked',
			'recipe',
			'link'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'style' => array(
				'type' => 'string',
				'enum' => array(
					'',
					'centered',
					'modern',
					'modern-centered'
				),
				'default' => ''
			),
			'width' => array(
				'type' => 'string',
				'default' => ''
			),
			'showImage' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showTitle' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showExcerpt' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showAuthor' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-details' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-details',
		'title' => 'Recipe Details',
		'category' => 'cooked',
		'description' => 'Show times, servings, difficulty and other details of a recipe.',
		'keywords' => array(
			'cooked',
			'time',
			'servings'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'details' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'string'
				),
				'default' => array(
					'author',
					'difficulty',
					'servings',
					'prep_time',
					'rest_time',
					'cook_time',
					'total_time',
					'taxonomies'
				)
			),
			'look' => array(
				'type' => 'string',
				'enum' => array(
					'classic',
					'modern'
				),
				'default' => 'classic'
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-directions' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-directions',
		'title' => 'Recipe Directions',
		'category' => 'cooked',
		'description' => 'Show only the directions of a recipe.',
		'keywords' => array(
			'cooked',
			'steps',
			'instructions'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'numbers' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showHeading' => array(
				'type' => 'boolean',
				'default' => false
			),
			'look' => array(
				'type' => 'string',
				'enum' => array(
					'classic',
					'modern'
				),
				'default' => 'classic'
			),
			'media' => array(
				'type' => 'string',
				'enum' => array(
					'below',
					'right'
				),
				'default' => 'below'
			),
			'mediaToggle' => array(
				'type' => 'boolean',
				'default' => false
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-gallery' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-gallery',
		'title' => 'Recipe Gallery',
		'category' => 'cooked',
		'description' => 'Show the photos and the video of a recipe.',
		'keywords' => array(
			'cooked',
			'images',
			'video'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'nav' => array(
				'type' => 'string',
				'enum' => array(
					'',
					'dots',
					'thumbs',
					'none'
				),
				'default' => ''
			),
			'ratio' => array(
				'type' => 'string',
				'enum' => array(
					'',
					'4/3',
					'3/2',
					'16/9',
					'1/1'
				),
				'default' => ''
			),
			'fit' => array(
				'type' => 'string',
				'enum' => array(
					'',
					'cover',
					'contain'
				),
				'default' => ''
			),
			'loop' => array(
				'type' => 'string',
				'enum' => array(
					'',
					'true',
					'false'
				),
				'default' => ''
			),
			'autoplay' => array(
				'type' => 'string',
				'enum' => array(
					'',
					'true',
					'false'
				),
				'default' => ''
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-ingredients' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-ingredients',
		'title' => 'Recipe Ingredients',
		'category' => 'cooked',
		'description' => 'Show only the ingredients of a recipe.',
		'keywords' => array(
			'cooked',
			'shopping'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'checkboxes' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showHeading' => array(
				'type' => 'boolean',
				'default' => false
			),
			'look' => array(
				'type' => 'string',
				'enum' => array(
					'classic',
					'modern'
				),
				'default' => 'classic'
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-list' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-list',
		'title' => 'Recipe List',
		'category' => 'cooked',
		'description' => 'Show a compact list of your newest recipes, or of recipes you choose.',
		'keywords' => array(
			'cooked',
			'recipes',
			'latest'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'recipes' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'number'
				),
				'default' => array(
					
				)
			),
			'orderby' => array(
				'type' => 'string',
				'enum' => array(
					'date',
					'modified',
					'rand'
				),
				'default' => 'date'
			),
			'show' => array(
				'type' => 'number',
				'default' => 5
			),
			'width' => array(
				'type' => 'string',
				'default' => ''
			),
			'showImage' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showAuthor' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-notes' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-notes',
		'title' => 'Recipe Notes',
		'category' => 'cooked',
		'description' => 'Show only the notes of a recipe.',
		'keywords' => array(
			'cooked',
			'tips'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'showHeading' => array(
				'type' => 'boolean',
				'default' => false
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'recipe-nutrition' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe-nutrition',
		'title' => 'Nutrition Facts',
		'category' => 'cooked',
		'description' => 'Show the nutrition facts of a recipe.',
		'keywords' => array(
			'cooked',
			'recipe',
			'calories'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'display' => array(
				'type' => 'string',
				'enum' => array(
					'label',
					'tiles'
				),
				'default' => 'label'
			),
			'tiles' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'string'
				),
				'default' => array(
					'calories',
					'protein',
					'carbs',
					'fat',
					'fiber',
					'sodium'
				)
			),
			'fullLabel' => array(
				'type' => 'boolean',
				'default' => true
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'related-recipes' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/related-recipes',
		'title' => 'Related Recipes',
		'category' => 'cooked',
		'description' => 'Show recipes that have something in common with a recipe.',
		'keywords' => array(
			'cooked',
			'recipe',
			'similar'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'title' => array(
				'type' => 'string'
			),
			'limit' => array(
				'type' => 'number',
				'default' => 4
			),
			'columns' => array(
				'type' => 'number',
				'default' => 2
			),
			'include' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'number'
				),
				'default' => array(
					
				)
			),
			'match' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'string',
					'enum' => array(
						'categories',
						'cuisines',
						'cooking_methods',
						'tags',
						'diets'
					)
				),
				'default' => array(
					'categories',
					'cuisines',
					'cooking_methods',
					'tags',
					'diets'
				)
			),
			'showImage' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showExcerpt' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showAuthor' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'roundup' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/roundup',
		'title' => 'Recipe Roundup',
		'category' => 'cooked',
		'description' => 'Show a numbered list of recipes with a note for each one, such as “10 soups for cold days”.',
		'keywords' => array(
			'cooked',
			'recipes',
			'collection'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'items' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'object',
					'properties' => array(
						'id' => array(
							'type' => 'number'
						),
						'note' => array(
							'type' => 'string'
						)
					)
				),
				'default' => array(
					
				)
			),
			'numbers' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showImage' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showExcerpt' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showAuthor' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'search' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/search',
		'title' => 'Recipe Search',
		'category' => 'cooked',
		'description' => 'Add a search box that finds recipes.',
		'keywords' => array(
			'cooked',
			'recipes',
			'find',
			'filter'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'showFilters' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showSorting' => array(
				'type' => 'boolean',
				'default' => true
			),
			'inlineFilters' => array(
				'type' => 'boolean',
				'default' => false
			),
			'compact' => array(
				'type' => 'boolean',
				'default' => false
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	),
	'timer' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/timer',
		'title' => 'Cooking Timer',
		'category' => 'cooked',
		'description' => 'Add a timer that readers can start.',
		'keywords' => array(
			'cooked',
			'clock',
			'countdown'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'label' => array(
				'type' => 'string',
				'default' => ''
			),
			'hours' => array(
				'type' => 'number',
				'default' => 0
			),
			'minutes' => array(
				'type' => 'number',
				'default' => 0
			),
			'seconds' => array(
				'type' => 'number',
				'default' => 0
			)
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'cooked-blocks',
		'editorStyle' => 'cooked-blocks-editor'
	)
);
