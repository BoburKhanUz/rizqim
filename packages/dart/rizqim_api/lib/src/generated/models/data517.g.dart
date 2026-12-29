// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data517.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data517 _$Data517FromJson(Map<String, dynamic> json) => Data517(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data517ToJson(Data517 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
