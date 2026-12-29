// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data515.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data515 _$Data515FromJson(Map<String, dynamic> json) => Data515(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data515ToJson(Data515 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
