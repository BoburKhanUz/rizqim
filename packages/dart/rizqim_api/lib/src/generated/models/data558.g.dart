// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data558.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data558 _$Data558FromJson(Map<String, dynamic> json) => Data558(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data558ToJson(Data558 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
