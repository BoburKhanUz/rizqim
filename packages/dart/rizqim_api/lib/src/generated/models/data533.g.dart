// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data533.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data533 _$Data533FromJson(Map<String, dynamic> json) => Data533(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data533ToJson(Data533 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
