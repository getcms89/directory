<?php

declare(strict_types=1);

namespace Cms89\Directory\UI;

use Cms89\Directory\Domain\EntryData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

final class EntryForm extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translations)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $label = fn (string $key, array $parameters = []): string => $this->translations->trans($key, $parameters, 'directory', $options['language']);
        if ($options['is_new']) {
            $builder->add('slug', TextType::class, [
                'mapped' => false, 'label' => $label('URL identifier'),
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 120), new Assert\Regex('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/')],
            ]);
        } else {
            $builder->add('version', HiddenType::class, [
                'mapped' => false, 'data' => (string) $options['version'],
                'constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A[1-9]\d{0,8}\z/')],
            ]);
        }

        $builder
            ->add('name', TextType::class, ['empty_data' => '', 'label' => $label('Name')])
            ->add('category', ChoiceType::class, [
                'empty_data' => '', 'label' => $label('Category'), 'placeholder' => $label('Choose a category'),
                'choices' => array_map('strval', array_keys($options['categories'])),
                'choice_value' => static fn (string|int|null $name): string => $options['categories'][$name ?? ''] ?? '',
                'choice_label' => static fn (string|int $name): string => (string) $name,
                'choice_translation_domain' => false,
                'invalid_message' => $label('Choose an existing category.'),
            ])
            ->add('address', TextType::class, ['empty_data' => '', 'label' => $label('Address')])
            ->add('description', TextareaType::class, ['empty_data' => '', 'label' => $label('Description'), 'attr' => ['rows' => 7, 'maxlength' => 3000]])
            ->add('descriptionDocument', HiddenType::class, ['required' => false])
            ->add('phone', TelType::class, ['required' => false, 'label' => $label('Phone')])
            ->add('hours', TextareaType::class, ['required' => false, 'label' => $label('Opening hours'), 'attr' => ['rows' => 3, 'maxlength' => 1000]])
            ->add('website', UrlType::class, ['required' => false, 'label' => $label('Website')])
            ->add('instagram', UrlType::class, ['required' => false, 'label' => $label('Instagram')])
            ->add('facebook', UrlType::class, ['required' => false, 'label' => $label('Facebook')])
            ->add('latitude', NumberType::class, ['required' => false, 'label' => $label('Latitude'), 'scale' => 7, 'html5' => true])
            ->add('longitude', NumberType::class, ['required' => false, 'label' => $label('Longitude'), 'scale' => 7, 'html5' => true])
            ->add('photo', FileType::class, [
                'mapped' => false, 'required' => false, 'label' => $label('Add a photo'),
                'constraints' => [new Assert\Image(maxSize: '2M', maxPixels: 20000000, mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])],
            ])
            ->add('photoAlt', TextType::class, [
                'mapped' => false, 'required' => false, 'label' => $label('Photo description'), 'constraints' => [new Assert\Length(max: 255)],
            ]);
        if ([] !== $options['photos']) {
            $builder->add('removePhotos', ChoiceType::class, [
                'mapped' => false, 'required' => false, 'multiple' => true, 'expanded' => true,
                'label' => $label('Remove photos'), 'choices' => array_keys($options['photos']),
                'choice_label' => static fn (string $id, int $key): string => $label('Photo').' '.($key + 1),
            ]);
            $number = 0;
            foreach ($options['photos'] as $id => $alt) {
                ++$number;
                $builder->add('photo_alt_'.$id, TextType::class, [
                    'mapped' => false, 'required' => false, 'label' => $label('Description of photo %number%', ['%number%' => $number]),
                    'data' => $alt,
                    'constraints' => [new Assert\Length(max: 255)],
                ]);
                $builder->add('photo_position_'.$id, IntegerType::class, [
                    'mapped' => false, 'required' => true, 'label' => $label('Display position of photo %number%', ['%number%' => $number]),
                    'data' => $number,
                    'constraints' => [new Assert\NotBlank(), new Assert\Range(min: 1, max: count($options['photos']))],
                    'attr' => ['min' => 1, 'max' => count($options['photos'])],
                ]);
            }
        }
        if ($options['administrator']) {
            $builder
                ->add('ownerEmail', EmailType::class, [
                    'mapped' => false, 'required' => false, 'label' => $label('Owner email'), 'data' => $options['owner_email'],
                    'constraints' => [new Assert\Email(), new Assert\Length(max: 254)],
                ])
                ->add('clearOwner', CheckboxType::class, [
                    'mapped' => false, 'required' => false, 'label' => $label('Clear ownership'),
                ])
                ->add('published', CheckboxType::class, [
                    'mapped' => false, 'required' => false, 'label' => $label('Published'), 'data' => $options['published'],
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EntryData::class, 'language' => 'en', 'translation_domain' => false, 'is_new' => false, 'version' => 1, 'photos' => [],
            'categories' => [], 'administrator' => false, 'owner_email' => null, 'published' => false,
        ]);
        $resolver->setAllowedTypes('is_new', 'bool')->setAllowedTypes('administrator', 'bool')
            ->setAllowedTypes('version', 'int')->setAllowedTypes('photos', 'array')->setAllowedTypes('categories', 'array')
            ->setAllowedTypes('owner_email', ['null', 'string'])->setAllowedTypes('published', 'bool')->setAllowedTypes('language', 'string');
    }
}
