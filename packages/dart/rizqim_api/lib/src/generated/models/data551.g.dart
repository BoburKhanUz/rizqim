// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data551.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data551 _$Data551FromJson(Map<String, dynamic> json) => Data551(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data551ToJson(Data551 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
