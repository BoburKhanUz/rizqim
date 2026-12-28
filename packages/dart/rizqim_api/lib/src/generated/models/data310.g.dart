// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data310.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data310 _$Data310FromJson(Map<String, dynamic> json) => Data310(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  balances: (json['balances'] as List<dynamic>)
      .map((e) => Balances.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary9.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data310ToJson(Data310 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'balances': instance.balances,
  'summary': instance.summary,
};
