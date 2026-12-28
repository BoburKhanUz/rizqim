// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data518.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data518 _$Data518FromJson(Map<String, dynamic> json) => Data518(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data518ToJson(Data518 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
