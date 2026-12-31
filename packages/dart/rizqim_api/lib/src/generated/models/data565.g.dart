// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data565.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data565 _$Data565FromJson(Map<String, dynamic> json) => Data565(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data565ToJson(Data565 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
