// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data420.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data420 _$Data420FromJson(Map<String, dynamic> json) => Data420(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data420ToJson(Data420 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
