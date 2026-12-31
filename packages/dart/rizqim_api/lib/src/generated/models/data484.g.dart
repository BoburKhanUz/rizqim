// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data484.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data484 _$Data484FromJson(Map<String, dynamic> json) => Data484(
  totalBefore: json['total_before'] as String,
  totalAfter: json['total_after'] as String,
  lost: Lost.fromJson(json['lost'] as Map<String, dynamic>),
  discount: Discount.fromJson(json['discount'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data484ToJson(Data484 instance) => <String, dynamic>{
  'total_before': instance.totalBefore,
  'total_after': instance.totalAfter,
  'lost': instance.lost,
  'discount': instance.discount,
};
