// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data462.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data462 _$Data462FromJson(Map<String, dynamic> json) => Data462(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data462ToJson(Data462 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
