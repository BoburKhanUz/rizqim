// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data552.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data552 _$Data552FromJson(Map<String, dynamic> json) => Data552(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data552ToJson(Data552 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
