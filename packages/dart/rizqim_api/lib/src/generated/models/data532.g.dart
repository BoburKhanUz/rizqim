// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data532.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data532 _$Data532FromJson(Map<String, dynamic> json) => Data532(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data532ToJson(Data532 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
