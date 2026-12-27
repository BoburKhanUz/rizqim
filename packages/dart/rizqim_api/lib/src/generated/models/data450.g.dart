// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data450.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data450 _$Data450FromJson(Map<String, dynamic> json) => Data450(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data450ToJson(Data450 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
