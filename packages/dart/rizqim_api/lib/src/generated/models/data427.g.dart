// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data427.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data427 _$Data427FromJson(Map<String, dynamic> json) => Data427(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data427ToJson(Data427 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
