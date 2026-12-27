// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data461.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data461 _$Data461FromJson(Map<String, dynamic> json) => Data461(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data461ToJson(Data461 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
