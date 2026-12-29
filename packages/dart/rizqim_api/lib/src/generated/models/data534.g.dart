// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data534.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data534 _$Data534FromJson(Map<String, dynamic> json) => Data534(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data534ToJson(Data534 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
