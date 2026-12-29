// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data319.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data319 _$Data319FromJson(Map<String, dynamic> json) => Data319(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  balances: (json['balances'] as List<dynamic>)
      .map((e) => Balances.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary9.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data319ToJson(Data319 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'balances': instance.balances,
  'summary': instance.summary,
};
