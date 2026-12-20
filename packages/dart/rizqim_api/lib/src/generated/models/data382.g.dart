// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data382.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data382 _$Data382FromJson(Map<String, dynamic> json) => Data382(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data382ToJson(Data382 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
