// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data402.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data402 _$Data402FromJson(Map<String, dynamic> json) => Data402(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data402ToJson(Data402 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
