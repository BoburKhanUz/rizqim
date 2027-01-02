// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data516.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data516 _$Data516FromJson(Map<String, dynamic> json) => Data516(
  totalBefore: json['total_before'] as String,
  totalAfter: json['total_after'] as String,
  lost: Lost.fromJson(json['lost'] as Map<String, dynamic>),
  discount: Discount.fromJson(json['discount'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data516ToJson(Data516 instance) => <String, dynamic>{
  'total_before': instance.totalBefore,
  'total_after': instance.totalAfter,
  'lost': instance.lost,
  'discount': instance.discount,
};
