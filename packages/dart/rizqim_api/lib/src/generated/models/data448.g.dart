// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data448.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data448 _$Data448FromJson(Map<String, dynamic> json) => Data448(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data448ToJson(Data448 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
