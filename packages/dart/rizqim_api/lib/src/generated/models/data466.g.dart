// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data466.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data466 _$Data466FromJson(Map<String, dynamic> json) => Data466(
  totalBefore: json['total_before'] as String,
  totalAfter: json['total_after'] as String,
  lost: Lost.fromJson(json['lost'] as Map<String, dynamic>),
  discount: Discount.fromJson(json['discount'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data466ToJson(Data466 instance) => <String, dynamic>{
  'total_before': instance.totalBefore,
  'total_after': instance.totalAfter,
  'lost': instance.lost,
  'discount': instance.discount,
};
