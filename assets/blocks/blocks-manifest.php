<?php
// This file is generated. Do not modify it manually.
return array(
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
					'type' => 'string',
					'enum' => array(
						'author',
						'difficulty',
						'servings',
						'units',
						'prep_time',
						'rest_time',
						'cook_time',
						'total_time',
						'taxonomies'
					)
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
