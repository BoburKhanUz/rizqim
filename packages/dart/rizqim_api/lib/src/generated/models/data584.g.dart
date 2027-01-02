// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data584.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data584 _$Data584FromJson(Map<String, dynamic> json) => Data584(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data584ToJson(Data584 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
