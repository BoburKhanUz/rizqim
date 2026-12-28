// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data507.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data507 _$Data507FromJson(Map<String, dynamic> json) => Data507(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data507ToJson(Data507 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
