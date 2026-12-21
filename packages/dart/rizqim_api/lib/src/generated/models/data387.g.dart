// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data387.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data387 _$Data387FromJson(Map<String, dynamic> json) => Data387(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data387ToJson(Data387 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
