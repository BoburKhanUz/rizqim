// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data540.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data540 _$Data540FromJson(Map<String, dynamic> json) => Data540(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data540ToJson(Data540 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
