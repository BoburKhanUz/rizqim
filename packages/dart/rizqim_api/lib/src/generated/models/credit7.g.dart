// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'credit7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Credit7 _$Credit7FromJson(Map<String, dynamic> json) => Credit7(
  sales: Sales13.fromJson(json['sales'] as Map<String, dynamic>),
  repayments: Repayments5.fromJson(json['repayments'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Credit7ToJson(Credit7 instance) => <String, dynamic>{
  'sales': instance.sales,
  'repayments': instance.repayments,
};
