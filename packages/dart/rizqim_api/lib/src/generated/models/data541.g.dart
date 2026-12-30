// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data541.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data541 _$Data541FromJson(Map<String, dynamic> json) => Data541(
  rating: json['rating'] as String,
  reviewCount: (json['review_count'] as num).toInt(),
);

Map<String, dynamic> _$Data541ToJson(Data541 instance) => <String, dynamic>{
  'rating': instance.rating,
  'review_count': instance.reviewCount,
};
