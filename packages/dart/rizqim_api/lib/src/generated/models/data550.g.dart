// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data550.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data550 _$Data550FromJson(Map<String, dynamic> json) => Data550(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data550ToJson(Data550 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
