// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data508.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data508 _$Data508FromJson(Map<String, dynamic> json) => Data508(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data508ToJson(Data508 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
