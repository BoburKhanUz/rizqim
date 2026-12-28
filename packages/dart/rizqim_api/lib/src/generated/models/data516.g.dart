// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data516.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data516 _$Data516FromJson(Map<String, dynamic> json) => Data516(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data516ToJson(Data516 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
