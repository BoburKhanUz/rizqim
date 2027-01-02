// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data566.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data566 _$Data566FromJson(Map<String, dynamic> json) => Data566(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data566ToJson(Data566 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
