// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data494.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data494 _$Data494FromJson(Map<String, dynamic> json) => Data494(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data494ToJson(Data494 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
