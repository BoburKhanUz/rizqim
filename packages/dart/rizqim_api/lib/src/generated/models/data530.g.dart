// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data530.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data530 _$Data530FromJson(Map<String, dynamic> json) => Data530(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data530ToJson(Data530 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
