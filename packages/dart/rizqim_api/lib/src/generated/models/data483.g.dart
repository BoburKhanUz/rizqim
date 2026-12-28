// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data483.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data483 _$Data483FromJson(Map<String, dynamic> json) => Data483(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data483ToJson(Data483 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
