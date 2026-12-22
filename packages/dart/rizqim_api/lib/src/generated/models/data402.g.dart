// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data402.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data402 _$Data402FromJson(Map<String, dynamic> json) => Data402(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data402ToJson(Data402 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
