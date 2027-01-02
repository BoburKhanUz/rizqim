// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data343.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data343 _$Data343FromJson(Map<String, dynamic> json) => Data343(
  branch: Branch16.fromJson(json['branch'] as Map<String, dynamic>),
  period: json['period'] as String,
  periodLabel: json['period_label'] as String,
  periods: (json['periods'] as List<dynamic>)
      .map((e) => Periods.fromJson(e as Map<String, dynamic>))
      .toList(),
  salesAttribution: json['sales_attribution'] as String,
  salesAttributionLabel: json['sales_attribution_label'] as String,
  salesAttributions: (json['sales_attributions'] as List<dynamic>)
      .map((e) => SalesAttributions.fromJson(e as Map<String, dynamic>))
      .toList(),
  componentTypes: (json['component_types'] as List<dynamic>)
      .map((e) => ComponentTypes.fromJson(e as Map<String, dynamic>))
      .toList(),
  guaranteeModes: (json['guarantee_modes'] as List<dynamic>)
      .map((e) => GuaranteeModes.fromJson(e as Map<String, dynamic>))
      .toList(),
  guaranteePer: (json['guarantee_per'] as List<dynamic>)
      .map((e) => GuaranteePer.fromJson(e as Map<String, dynamic>))
      .toList(),
  percentBases: (json['percent_bases'] as List<dynamic>)
      .map((e) => PercentBases.fromJson(e as Map<String, dynamic>))
      .toList(),
  eventTypes: (json['event_types'] as List<dynamic>)
      .map((e) => EventTypes.fromJson(e as Map<String, dynamic>))
      .toList(),
  roles: (json['roles'] as List<dynamic>)
      .map((e) => Roles4.fromJson(e as Map<String, dynamic>))
      .toList(),
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff17.fromJson(e as Map<String, dynamic>))
      .toList(),
  rules: (json['rules'] as List<dynamic>)
      .map((e) => Rules3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data343ToJson(Data343 instance) => <String, dynamic>{
  'branch': instance.branch,
  'period': instance.period,
  'period_label': instance.periodLabel,
  'periods': instance.periods,
  'sales_attribution': instance.salesAttribution,
  'sales_attribution_label': instance.salesAttributionLabel,
  'sales_attributions': instance.salesAttributions,
  'component_types': instance.componentTypes,
  'guarantee_modes': instance.guaranteeModes,
  'guarantee_per': instance.guaranteePer,
  'percent_bases': instance.percentBases,
  'event_types': instance.eventTypes,
  'roles': instance.roles,
  'staff': instance.staff,
  'rules': instance.rules,
};
