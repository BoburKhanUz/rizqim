// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data443.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data443 _$Data443FromJson(Map<String, dynamic> json) => Data443(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data443ToJson(Data443 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
